<?php
require_once __DIR__ . '/../app/auth.php';
$customerId = requireLogin('customer');
require_once __DIR__ . '/../app/queries/history.php';
require_once __DIR__ . '/../app/queries/orders.php';
require_once __DIR__ . '/../app/queries/bookings.php';
require_once __DIR__ . '/../app/queries/emergency.php';
require_once __DIR__ . '/../app/includes/order-summary.php';

const HISTORY_BOOKING_LABELS = ['booked' => 'Booked', 'open' => 'In the workshop', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
const HISTORY_BOOKING_CLASSES = ['booked' => 'none', 'open' => 'on', 'completed' => 'done', 'cancelled' => 'off'];
const HISTORY_REQUEST_LABELS = [
    'pending' => 'Waiting for a shop', 'accepted' => 'Accepted', 'dispatched' => 'Mechanic on the way',
    'out_for_delivery' => 'Battery on the way', 'delivered' => 'Delivered', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
];
const PAYMENT_STATUS_CLASSES = ['settled' => 'done', 'pending' => 'none', 'failed' => 'off'];

function paymentFor(array $p): string
{
    $id = (int) $p['activity_id'];
    return match ($p['kind']) {
        'order' => "Order #$id",
        'emergency_order' => "Order #$id (emergency #" . (int) $p['emergency_request_id'] . ')',
        'emergency' => "Emergency request #$id",
        'booking' => "Booking #$id",
        default => "Activity #$id",
    };
}

try {
    $all = ['pending', 'accepted', 'ready', 'collected', 'out_for_delivery', 'delivered', 'completed', 'cancelled'];
    $orders = orderList('customer', $customerId, $all, 200);
    $bookings = customerBookings($customerId, 200);
    $requests = emergencyList('customer', $customerId, 200);
    $payments = customerPayments($customerId);
    $totals = customerPaymentTotals($customerId);
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Your history could not be loaded. Please try again.');
}

$pageTitle = 'My history';
$activePage = 'dashboard';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css', '/assets/css/reports.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>My history</h1>
    <p class="muted">Everything done through your account: battery orders, service bookings, emergency requests and payments. Walk-in work a shop records only by plate is not linked to your account.</p>

    <dl class="report-tiles">
        <div><dt>Battery orders</dt><dd><?= count($orders) ?></dd></div>
        <div><dt>Service bookings</dt><dd><?= count($bookings) ?></dd></div>
        <div><dt>Emergency requests</dt><dd><?= count($requests) ?></dd></div>
        <div><dt>Paid</dt><dd><?= h(bdt($totals['settled'])) ?></dd></div>
        <div><dt>Payment pending</dt><dd><?= h(bdt($totals['pending'])) ?></dd></div>
    </dl>
    <nav class="report-jump" aria-label="History sections">
        <a href="#orders-title">Orders</a> <a href="#bookings-title">Bookings</a>
        <a href="#requests-title">Emergency requests</a> <a href="#payments-title">Payments</a>
    </nav>

    <section class="panel" aria-labelledby="orders-title">
        <h2 id="orders-title">Battery orders</h2>
        <?php if (!$orders): ?>
            <p>No orders yet. <a href="/batteries.php">Browse batteries</a>.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table stacked">
                    <thead><tr><th scope="col">Order</th><th scope="col">Placed</th><th scope="col">Shop</th><th scope="col">Batteries</th>
                        <th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="num">Total</th></tr></thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <th scope="row" data-label="Order"><a href="/orders.php?id=<?= (int) $o['activity_id'] ?>">#<?= (int) $o['activity_id'] ?></a></th>
                                <td data-label="Placed"><?= h(showTime($o['created_at'])) ?></td>
                                <td data-label="Shop"><?= h($o['shop_name']) ?></td>
                                <td data-label="Batteries"><span><?= h($o['items']) ?></span></td>
                                <td data-label="Type"><?= $o['emergency_request_id'] ? 'Emergency delivery' : ($o['sales_channel'] === 'counter' ? 'Counter sale' : ($o['fulfillment_type'] === 'delivery' ? 'Delivery' : 'Pickup')) ?></td>
                                <td data-label="Status"><span class="status <?= orderStatusClass($o['order_status']) ?>"><?= h(orderStatusLabel($o['order_status'])) ?></span></td>
                                <td class="num" data-label="Total"><?= h(bdt($o['total_amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="bookings-title">
        <h2 id="bookings-title">Service bookings</h2>
        <?php if (!$bookings): ?>
            <p>No bookings yet. <a href="/bookings.php">Book servicing or repair</a>.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table stacked">
                    <thead><tr><th scope="col">Booking</th><th scope="col">Appointment</th><th scope="col">Shop</th><th scope="col">Bike</th>
                        <th scope="col">Work</th><th scope="col">Status</th><th scope="col" class="num">Cost</th></tr></thead>
                    <tbody>
                        <?php foreach ($bookings as $b): ?>
                            <tr>
                                <th scope="row" data-label="Booking">#<?= (int) $b['activity_id'] ?></th>
                                <td data-label="Appointment"><?= h(showTime($b['appointment_at'])) ?></td>
                                <td data-label="Shop"><?= h($b['shop_name']) ?></td>
                                <td data-label="Bike"><?= h($b['plate_number'] . ' · ' . $b['model_name']) ?></td>
                                <td data-label="Work"><span><?= h($b['problem_description']) ?><?= $b['work_notes'] ? '<br><small>' . h($b['work_notes']) . '</small>' : '' ?></span></td>
                                <td data-label="Status"><span class="status <?= HISTORY_BOOKING_CLASSES[$b['job_status']] ?>"><?= h(HISTORY_BOOKING_LABELS[$b['job_status']]) ?></span></td>
                                <td class="num" data-label="Cost"><?= $b['job_status'] === 'completed' ? h(bdt($b['cost'])) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="requests-title">
        <h2 id="requests-title">Emergency requests</h2>
        <?php if (!$requests): ?>
            <p>No emergency requests.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table stacked">
                    <thead><tr><th scope="col">Request</th><th scope="col">Sent</th><th scope="col">Needed</th><th scope="col">Handled by</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($requests as $r): ?>
                            <tr>
                                <th scope="row" data-label="Request"><a href="/emergency.php">#<?= (int) $r['activity_id'] ?></a></th>
                                <td data-label="Sent"><?= h(showTime($r['created_at'])) ?></td>
                                <td data-label="Needed"><?= $r['request_type'] === 'battery_delivery' ? 'Battery ' . h($r['battery']) : 'Mechanic for ' . h($r['bike']) ?><?= $r['order_id'] ? ' · <a href="/orders.php?id=' . (int) $r['order_id'] . '">order #' . (int) $r['order_id'] . '</a>' : '' ?></td>
                                <td data-label="Handled by"><?= $r['handling_shop'] ? h($r['handling_shop']) : '—' ?></td>
                                <td data-label="Status"><span class="status <?= $r['request_status'] === 'cancelled' ? 'off' : (in_array($r['request_status'], ['delivered', 'completed'], true) ? 'done' : ($r['request_status'] === 'pending' ? 'none' : 'on')) ?>"><?= h(HISTORY_REQUEST_LABELS[$r['request_status']]) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="payments-title">
        <h2 id="payments-title">Payments</h2>
        <?php if (!$payments): ?>
            <p>No payments yet.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table stacked">
                    <thead><tr><th scope="col">Recorded</th><th scope="col">For</th><th scope="col">Shop</th><th scope="col">Method</th><th scope="col">Status</th><th scope="col" class="num">Amount</th></tr></thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td data-label="Recorded"><?= h(showTime($p['recorded_at'])) ?></td>
                                <th scope="row" data-label="For"><?= h(paymentFor($p)) ?></th>
                                <td data-label="Shop"><?= h($p['shop_name'] ?? '—') ?></td>
                                <td data-label="Method"><?= h($p['payment_method']) ?></td>
                                <td data-label="Status"><span class="status <?= PAYMENT_STATUS_CLASSES[$p['payment_status']] ?>"><?= h(ucfirst($p['payment_status'])) ?></span></td>
                                <td class="num" data-label="Amount"><?= h(bdt($p['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted">Payments are a dummy record: nothing is charged to a real bKash, Nagad or card account.</p>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
