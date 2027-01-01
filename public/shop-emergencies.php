<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/emergency.php';

$labels = ['pending' => 'Waiting for a shop', 'accepted' => 'Accepted', 'dispatched' => 'Mechanic on the way',
           'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/shop-emergencies.php');
    try {
        $requestId = positiveId(postValue('request_id'));
        if ($requestId === null) throw new InvalidArgumentException('That request was not sent to your shop.');
        $action = postValue('action');
        if ($action === 'accept') {
            acceptEmergency($operatorId, $requestId, dhakaNow());
            flash('success', "You accepted request #$requestId. Call the customer and head out.");
        } elseif ($action === 'decline') {
            declineEmergency($operatorId, $requestId);
            flash('success', "Request #$requestId declined.");
        } elseif (in_array($action, ['dispatch', 'complete', 'cancel'], true)) {
            $charge = null;
            if ($action === 'complete' && trim(postValue('charge')) !== '') {
                $charge = moneyValue(postValue('charge'));
                if ($charge === null) throw new InvalidArgumentException('Enter a charge from 0.00 to 9999999999.99.');
            }
            $method = $action === 'complete' ? postValue('payment_method') : null;
            $next = progressEmergency($operatorId, $requestId, $action, $method, $charge, dhakaNow());
            flash('success', "Request #$requestId: " . $labels[$next] . '.');
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/shop-emergencies.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Emergency step failed with code ' . $exception->getCode());
        $error = 'The request could not be updated. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $all = $verified ? emergencyList('shop', (int) $shop['shop_id']) : [];
    $mechanicRate = null;
    foreach ($verified ? serviceCatalogForShop((int) $shop['shop_id']) : [] as $service) {
        if ((int) $service['service_type_id'] === SERVICE_MECHANIC) $mechanicRate = $service['service_rate'];
    }
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Emergency requests could not be loaded. Please try again.');
}
$shopId = (int) $shop['shop_id'];
$incoming = array_filter($all, fn($r) => $r['request_status'] === 'pending' && $r['assignment_status'] === 'routed');
$active = array_filter($all, fn($r) => (int) $r['handling_shop_id'] === $shopId && in_array($r['request_status'], ['accepted', 'dispatched', 'out_for_delivery'], true));
$history = array_filter($all, fn($r) => !in_array($r, $incoming, true) && !in_array($r, $active, true));

$pageTitle = 'Emergency requests';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css', '/assets/css/orders.css', '/assets/css/emergency.css'];
require __DIR__ . '/../app/includes/header.php';

function requestSummary(array $r): string
{
    return ($r['request_type'] === 'battery_delivery' ? 'Battery delivery · ' . h($r['battery']) : 'Mechanic visit · ' . h($r['bike']))
        . ' · ' . number_format((float) $r['distance_km'], 1) . ' km away · sent ' . h(showTime($r['created_at']));
}

function actionForm(int $id, string $action, string $label, string $class, string $extra = ''): string
{
    return '<form method="post">' . csrfField() . formOnceField()
        . '<input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="' . h($action) . '">'
        . $extra . '<button class="' . $class . '" type="submit">' . h($label) . '</button></form>';
}
?>
<main id="main" class="workspace ops emergency">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Emergency requests</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · Requests are sent to the nearest suitable shops. The first to accept handles it.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php else: ?>
        <section class="panel" aria-labelledby="incoming-title">
            <h2 id="incoming-title">New requests (<?= count($incoming) ?>)</h2>
            <?php if (!$incoming): ?><p>No requests are waiting for your answer.</p><?php else: ?>
                <ul class="work-list">
                    <?php foreach ($incoming as $r): $id = (int) $r['activity_id']; ?>
                        <li class="work-item">
                            <div class="work-head"><strong>Request #<?= $id ?></strong><span class="status none">Waiting</span></div>
                            <p class="work-meta"><?= requestSummary($r) ?></p>
                            <p class="map-link"><a href="https://www.google.com/maps?q=<?= h((float) $r['latitude'] . ',' . (float) $r['longitude']) ?>" target="_blank" rel="noopener">Open location in Google Maps</a></p>
                            <div class="button-row">
                                <?= actionForm($id, 'accept', 'Accept request', 'primary') ?>
                                <?= actionForm($id, 'decline', 'Decline', 'secondary') ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="active-title">
            <h2 id="active-title">Handling now (<?= count($active) ?>)</h2>
            <?php if (!$active): ?><p>Nothing in progress.</p><?php else: ?>
                <ul class="work-list">
                    <?php foreach ($active as $r): $id = (int) $r['activity_id']; $isBattery = $r['request_type'] === 'battery_delivery'; $status = $r['request_status']; ?>
                        <li class="work-item">
                            <div class="work-head"><strong>Request #<?= $id ?></strong><span class="status on"><?= h($labels[$status]) ?></span></div>
                            <p class="work-meta"><?= requestSummary($r) ?> · customer <?= h($r['customer_phone']) ?></p>
                            <p class="map-link"><a href="https://www.google.com/maps?q=<?= h((float) $r['latitude'] . ',' . (float) $r['longitude']) ?>" target="_blank" rel="noopener">Open location in Google Maps</a>
                                <?= $r['order_id'] ? ' · <a href="/shop-orders.php?id=' . (int) $r['order_id'] . '">linked sale #' . (int) $r['order_id'] . '</a>' : '' ?></p>
                            <div class="button-row">
                                <?php if ($status === 'accepted'): ?>
                                    <?= actionForm($id, 'dispatch', $isBattery ? 'Mark out for delivery' : 'Mark mechanic dispatched', 'primary') ?>
                                    <?= actionForm($id, 'cancel', 'Cancel', 'secondary') ?>
                                <?php else: ?>
                                    <?php
                                    $methods = '';
                                    foreach (PAYMENT_METHODS as $value => $label) $methods .= '<option value="' . h($value) . '">' . h($label) . '</option>';
                                    $fields = '<label>Paid with<select name="payment_method">' . $methods . '</select></label>';
                                    if (!$isBattery) {
                                        $fields .= '<label>Charge (BDT)<input name="charge" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="' . h((string) $mechanicRate) . '" required></label>';
                                    }
                                    ?>
                                    <div class="complete-form"><?= actionForm($id, 'complete', $isBattery ? 'Mark delivered (complete sale)' : 'Mark visit completed', 'primary', $fields) ?></div>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="history-title">
            <h2 id="history-title">Past requests</h2>
            <?php if (!$history): ?><p>None yet.</p><?php else: ?>
                <ul class="work-list">
                    <?php foreach ($history as $r): $mine = (int) $r['handling_shop_id'] === $shopId; ?>
                        <li class="work-item">
                            <div class="work-head"><strong>Request #<?= (int) $r['activity_id'] ?></strong>
                                <span class="status <?= $mine && in_array($r['request_status'], ['delivered', 'completed'], true) ? 'done' : 'none' ?>">
                                    <?= $mine ? h($labels[$r['request_status']]) : ($r['assignment_status'] === 'declined' ? 'You declined' : ($r['request_status'] === 'cancelled' ? 'Cancelled by customer' : 'Taken by another shop')) ?>
                                </span></div>
                            <p class="work-meta"><?= requestSummary($r) ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
