<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/orders.php';
require_once __DIR__ . '/../app/includes/order-summary.php';

// The next buttons an operator sees for each status and fulfillment type.
function nextActions(array $order): array
{
    $buttons = [];
    foreach (ORDER_ACTIONS as $action => $rule) {
        if (in_array($order['order_status'], $rule['from'], true)
            && ($rule['type'] === null || $rule['type'] === $order['fulfillment_type'])) {
            $buttons[$action] = ['accept' => 'Accept order', 'ready' => 'Mark ready for pickup',
                'dispatch' => 'Mark out for delivery', 'collected' => 'Mark collected (complete sale)',
                'delivered' => 'Mark delivered (complete sale)', 'cancel' => 'Cancel order'][$action];
        }
    }
    return $buttons;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $orderId = positiveId(postValue('order_id'));
    startOperatorPost($orderId ? '/shop-orders.php?id=' . $orderId : '/shop-orders.php');
    try {
        if ($orderId === null) throw new InvalidArgumentException('That order does not belong to your shop.');
        $status = advanceOrder($operatorId, $orderId, postValue('action'), dhakaNow());
        flash('success', "Order #$orderId: " . orderStatusLabel($status) . '.');
        redirectTo('/shop-orders.php?id=' . $orderId);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Order step failed with code ' . $exception->getCode());
        $error = 'The order could not be updated. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $shopId = (int) $shop['shop_id'];
    $detailId = positiveId($_GET['id'] ?? ($_POST['order_id'] ?? null));
    $order = ($verified && $detailId) ? orderDetail('shop', $shopId, $detailId) : null;
    $items = $order ? orderItems($detailId) : [];
    $current = $verified ? orderList('shop', $shopId, ['pending', 'accepted', 'ready', 'out_for_delivery']) : [];
    $past = $verified ? orderList('shop', $shopId, ['collected', 'delivered', 'completed', 'cancelled']) : [];
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Orders could not be loaded. Please try again.');
}
if ($verified && $detailId && !$order) {
    http_response_code(404);
    $error = $error ?: 'That order does not belong to your shop.';
}

$pageTitle = 'Orders';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css', '/assets/css/orders.css'];
require __DIR__ . '/../app/includes/header.php';

function shopOrderRows(array $orders): void
{ ?>
    <ul class="work-list">
        <?php foreach ($orders as $o): ?>
            <li class="work-item">
                <div class="work-head">
                    <strong><a href="/shop-orders.php?id=<?= (int) $o['activity_id'] ?>">Order #<?= (int) $o['activity_id'] ?></a></strong>
                    <span><?= $o['sales_channel'] === 'counter' ? 'Counter sale' : ($o['emergency_request_id'] ? 'Emergency delivery' : ($o['fulfillment_type'] === 'delivery' ? 'Delivery' : 'Pickup')) ?></span>
                    <span class="status <?= orderStatusClass($o['order_status']) ?>"><?= h(orderStatusLabel($o['order_status'])) ?></span>
                </div>
                <p class="work-meta"><?= h($o['items']) ?> · <?= h(bdt($o['total_amount'])) ?> · <?= h(showTime($o['created_at'])) ?><?= $o['customer_phone'] ? ' · customer ' . h($o['customer_phone']) : ' · walk-in' ?></p>
            </li>
        <?php endforeach; ?>
    </ul>
<?php }
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Battery orders</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · Stock goes down when a sale completes. <a href="/counter-sale.php">Record a counter sale</a></p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php else: ?>
        <?php if ($order): ?>
            <section class="panel" aria-labelledby="detail-title">
                <h2 id="detail-title">Order #<?= (int) $order['activity_id'] ?> · <span class="status <?= orderStatusClass($order['order_status']) ?>"><?= h(orderStatusLabel($order['order_status'])) ?></span></h2>
                <p class="work-meta">Placed <?= h(showTime($order['created_at'])) ?><?= $order['customer_phone'] ? ' · customer ' . h($order['customer_phone']) : ' · walk-in' ?><?= $order['sale_completed_at'] ? ' · sold ' . h(showTime($order['sale_completed_at'])) : '' ?></p>
                <?php renderOrderSteps($order); ?>
                <?php if ($order['fulfillment_type'] === 'delivery' && !$order['emergency_request_id']): ?><p><strong>Deliver to:</strong> <?= h($order['delivery_address']) ?></p><?php endif; ?>
                <?php renderOrderItems($order, $items); ?>
                <?php if ($order['emergency_request_id']): ?>
                    <p class="notice">Emergency delivery for request #<?= (int) $order['emergency_request_id'] ?>. Update it on the <a href="/shop-emergencies.php">Emergency requests</a> page.</p>
                <?php elseif ($order['sales_channel'] === 'online' && ($buttons = nextActions($order))): ?>
                    <div class="button-row">
                        <?php foreach ($buttons as $action => $label): ?>
                            <form method="post">
                                <?= csrfField() ?><?= formOnceField() ?>
                                <input type="hidden" name="order_id" value="<?= (int) $order['activity_id'] ?>">
                                <input type="hidden" name="action" value="<?= h($action) ?>">
                                <button class="<?= $action === 'cancel' ? 'secondary' : 'primary' ?>" type="submit"<?= $action === 'cancel' ? ' data-confirm="Cancel this order?"' : '' ?>><?= h($label) ?></button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <p><a href="/shop-orders.php">All orders</a></p>
            </section>
        <?php endif; ?>

        <section class="panel" aria-labelledby="current-title">
            <h2 id="current-title">Open online orders (<?= count($current) ?>)</h2>
            <?php if (!$current): ?><p>No open orders.</p><?php else: shopOrderRows($current); endif; ?>
        </section>
        <section class="panel" aria-labelledby="past-title">
            <h2 id="past-title">Completed and cancelled</h2>
            <?php if (!$past): ?><p>No finished orders yet.</p><?php else: shopOrderRows($past); endif; ?>
        </section>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
