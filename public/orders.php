<?php
require_once __DIR__ . '/../app/auth.php';
$customerId = requireLogin('customer');
require_once __DIR__ . '/../app/queries/orders.php';
require_once __DIR__ . '/../app/includes/order-summary.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $orderId = positiveId(postValue('order_id'));
    startOperatorPost($orderId ? '/orders.php?id=' . $orderId : '/orders.php');
    try {
        if (postValue('action') !== 'cancel' || $orderId === null) {
            throw new InvalidArgumentException('Choose an action.');
        }
        cancelOwnOrder($customerId, $orderId, dhakaNow());
        flash('success', "Order #$orderId cancelled.");
        redirectTo('/orders.php?id=' . $orderId);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Order cancel failed with code ' . $exception->getCode());
        $error = 'The order could not be cancelled. Please try again.';
    }
}

$detailId = positiveId($_GET['id'] ?? ($_POST['order_id'] ?? null));
try {
    $order = $detailId ? orderDetail('customer', $customerId, $detailId) : null;
    $items = $order ? orderItems($detailId) : [];
    $current = orderList('customer', $customerId, ['pending', 'accepted', 'ready', 'out_for_delivery']);
    $past = orderList('customer', $customerId, ['collected', 'delivered', 'completed', 'cancelled']);
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Your orders could not be loaded. Please try again.');
}
if ($detailId && !$order) {
    http_response_code(404);
    $error = $error ?: 'That order is not on your account.';
}

$pageTitle = 'My orders';
$activePage = 'dashboard';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css', '/assets/css/orders.css'];
require __DIR__ . '/../app/includes/header.php';

function orderRows(array $orders): void
{ ?>
    <ul class="work-list">
        <?php foreach ($orders as $o): ?>
            <li class="work-item">
                <div class="work-head">
                    <strong><a href="/orders.php?id=<?= (int) $o['activity_id'] ?>">Order #<?= (int) $o['activity_id'] ?></a></strong>
                    <span><?= h($o['shop_name']) ?></span>
                    <span class="status <?= orderStatusClass($o['order_status']) ?>"><?= h(orderStatusLabel($o['order_status'])) ?></span>
                </div>
                <p class="work-meta"><?= h($o['items']) ?> · <?= h(bdt($o['total_amount'])) ?> · <?= $o['fulfillment_type'] === 'delivery' ? 'Delivery' : ($o['sales_channel'] === 'counter' ? 'Counter sale' : 'Pickup') ?> · <?= h(showTime($o['created_at'])) ?></p>
            </li>
        <?php endforeach; ?>
    </ul>
<?php }
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>My orders</h1>
    <p class="muted">Track battery orders and see purchases linked to your account, with warranty dates.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if ($order): ?>
        <section class="panel" aria-labelledby="detail-title">
            <h2 id="detail-title">Order #<?= (int) $order['activity_id'] ?> · <span class="status <?= orderStatusClass($order['order_status']) ?>"><?= h(orderStatusLabel($order['order_status'])) ?></span></h2>
            <p class="work-meta">
                <a href="/shop.php?id=<?= (int) $order['shop_id'] ?>"><?= h($order['shop_name']) ?></a> · <?= h($order['street_address']) ?>, <?= h($order['area']) ?> · placed <?= h(showTime($order['created_at'])) ?>
                <?= $order['sale_completed_at'] ? ' · sold ' . h(showTime($order['sale_completed_at'])) : '' ?>
            </p>
            <?php renderOrderSteps($order); ?>
            <p><?= $order['emergency_request_id']
                ? 'Emergency delivery to the location in <a href="/emergency.php">request #' . (int) $order['emergency_request_id'] . '</a>.'
                : ($order['fulfillment_type'] === 'delivery'
                ? 'Home delivery to: ' . h($order['delivery_address'])
                : ($order['sales_channel'] === 'counter' ? 'Bought at the shop counter.' : 'Store pickup at the shop address above.')) ?></p>
            <?php renderOrderItems($order, $items); ?>
            <?php if ($order['order_status'] === 'pending' && !$order['emergency_request_id']): ?>
                <form method="post" class="button-row">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="order_id" value="<?= (int) $order['activity_id'] ?>">
                    <button class="secondary" type="submit" data-confirm="Cancel order #<?= (int) $order['activity_id'] ?>?">Cancel order</button>
                </form>
                <p>You can cancel until the shop accepts the order.</p>
            <?php endif; ?>
            <p><a href="/orders.php">All my orders</a></p>
        </section>
    <?php endif; ?>

    <section class="panel" aria-labelledby="current-title">
        <h2 id="current-title">In progress (<?= count($current) ?>)</h2>
        <?php if (!$current): ?><p>No orders in progress. <a href="/batteries.php">Browse batteries</a> and order from a shop page.</p><?php else: orderRows($current); endif; ?>
    </section>
    <section class="panel" aria-labelledby="past-title">
        <h2 id="past-title">Past orders and purchases</h2>
        <?php if (!$past): ?><p>Nothing yet.</p><?php else: orderRows($past); endif; ?>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
