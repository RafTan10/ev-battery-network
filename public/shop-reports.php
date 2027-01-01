<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/operator.php';
require_once __DIR__ . '/../app/queries/reports.php';
require_once __DIR__ . '/../app/includes/order-summary.php';

$range = reportRange($_GET, dhakaNow());
try {
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $shopId = (int) $shop['shop_id'];
    if ($verified) {
        $payments = paymentSummary($shopId, $range);
        $sales = salesSummary($shopId, $range);
        $statuses = orderStatusSummary($shopId, $range);
        $best = bestSellers($shopId, $range);
        $services = serviceSummary($shopId, $range);
        $routes = shopEmergencySummary($shopId, $range);
        $lowStock = (int) reportRows('SELECT COUNT(*) AS n FROM low_stock WHERE shop_id = ?', 'i', [$shopId])[0]['n'];
    }
} catch (Throwable $exception) {
    error_log('Shop report failed with code ' . $exception->getCode());
    http_response_code(503);
    exit('The report could not be loaded. Please try again.');
}

$pageTitle = 'Shop reports';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css', '/assets/css/reports.css'];
$reportPage = '/shop-reports.php';
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Shop reports</h1>
    <p class="muted"><?= h($shop['shop_name']) ?><?= $verified ? ' · ' . h($range['label']) . ' (Dhaka time)' : '' ?></p>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php else:
        $settled = sumMoney(array_filter($payments, fn($r) => $r['payment_status'] === 'settled'), 'amount');
        $pending = sumMoney(array_filter($payments, fn($r) => $r['payment_status'] === 'pending'), 'amount');
        $serviceCharges = sumMoney([['v' => $services['jobs']['charges']], ['v' => $services['charging']['charges']], ['v' => $services['swaps']['charges']]], 'v');
        $routeCounts = array_column($routes, 'requests', 'assignment_status');
    ?>
        <?php require __DIR__ . '/../app/includes/report-range.php'; ?>

        <dl class="report-tiles">
            <div><dt>Settled payments</dt><dd><?= h(bdt($settled)) ?><small><?= h(bdt($pending)) ?> still pending</small></dd></div>
            <div><dt>Battery sales</dt><dd><?= (int) array_sum(array_column($sales, 'sales')) ?><small><?= countOf(array_sum(array_column($sales, 'units')), 'unit', 'units') ?> · <?= h(bdt(sumMoney($sales, 'value'))) ?></small></dd></div>
            <div><dt>Service charges</dt><dd><?= h(bdt($serviceCharges)) ?><small>Jobs, charging and swaps</small></dd></div>
            <div><dt>Emergency requests</dt><dd><?= (int) array_sum($routeCounts) ?><small><?= (int) ($routeCounts['accepted'] ?? 0) ?> accepted · <?= (int) ($routeCounts['declined'] ?? 0) ?> declined</small></dd></div>
            <div><dt>Low stock now</dt><dd><?= $lowStock ?><small><a href="/inventory.php">Open inventory</a></small></dd></div>
        </dl>

        <div class="report-grid">
            <section class="panel" aria-labelledby="pay-title">
                <h2 id="pay-title">Payments by method</h2>
                <?php if (!$payments): ?>
                    <p>No payments recorded in this period.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><th scope="col">Method</th><th scope="col">Status</th><th scope="col" class="num">Payments</th><th scope="col" class="num">Amount</th></tr></thead>
                        <tbody>
                            <?php foreach ($payments as $row): ?>
                                <tr><th scope="row"><?= h($row['payment_method']) ?></th><td><?= h(ucfirst($row['payment_status'])) ?></td>
                                    <td class="num"><?= (int) $row['payments'] ?></td><td class="num"><?= h(bdt($row['amount'])) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="muted">Battery sales and mechanic visits record a dummy payment. Walk-in jobs, charging and swaps do not, so they appear under services below.</p>
                <?php endif; ?>
            </section>

            <section class="panel" aria-labelledby="sales-title">
                <h2 id="sales-title">Completed battery sales</h2>
                <?php if (!$sales): ?>
                    <p>No sales completed in this period.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><th scope="col">Channel</th><th scope="col" class="num">Sales</th><th scope="col" class="num">Units</th><th scope="col" class="num">Value</th></tr></thead>
                        <tbody>
                            <?php foreach ($sales as $row): ?>
                                <tr><th scope="row"><?= h($row['channel']) ?></th><td class="num"><?= (int) $row['sales'] ?></td>
                                    <td class="num"><?= (int) $row['units'] ?></td><td class="num"><?= h(bdt($row['value'])) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr><th scope="row">Total</th><td class="num"><?= (int) array_sum(array_column($sales, 'sales')) ?></td>
                            <td class="num"><?= (int) array_sum(array_column($sales, 'units')) ?></td><td class="num"><?= h(bdt(sumMoney($sales, 'value'))) ?></td></tr></tfoot>
                    </table>
                    <p class="muted">Value includes <?= h(bdt(sumMoney($sales, 'delivery_fees'))) ?> in delivery fees.</p>
                <?php endif; ?>
            </section>

            <section class="panel" aria-labelledby="best-title">
                <h2 id="best-title">Best-selling batteries</h2>
                <?php if (!$best): ?>
                    <p>No batteries sold in this period.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><th scope="col">Model</th><th scope="col" class="num">Units</th><th scope="col" class="num">Battery value</th></tr></thead>
                        <tbody>
                            <?php foreach ($best as $row): ?>
                                <tr><th scope="row"><?= h($row['model_number']) ?> <small><?= h($row['brand_name']) ?></small></th>
                                    <td class="num"><?= (int) $row['units'] ?></td><td class="num"><?= h(bdt($row['value'])) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="panel" aria-labelledby="orders-title">
                <h2 id="orders-title">Orders placed, by status now</h2>
                <?php if (!$statuses): ?>
                    <p>No orders placed in this period.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><th scope="col">Status</th><th scope="col" class="num">Orders</th></tr></thead>
                        <tbody>
                            <?php foreach ($statuses as $row): ?>
                                <tr><th scope="row"><span class="status <?= orderStatusClass($row['order_status']) ?>"><?= h(orderStatusLabel($row['order_status'])) ?></span></th>
                                    <td class="num"><?= (int) $row['orders'] ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        </div>

        <section class="panel" aria-labelledby="svc-title">
            <h2 id="svc-title">Services</h2>
            <table class="data-table">
                <thead><tr><th scope="col">Service</th><th scope="col">Activity</th><th scope="col" class="num">Charges</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Servicing and repair</th>
                        <td><?= (int) $services['jobs']['completed'] ?> completed · <?= (int) $services['jobs']['current'] ?> open or booked · <?= (int) $services['jobs']['cancelled'] ?> cancelled · <?= (int) $services['jobs']['booked_online'] ?> booked by customers</td>
                        <td class="num"><?= h(bdt(sumMoney([$services['jobs']], 'charges'))) ?></td></tr>
                    <tr><th scope="row">Charging</th>
                        <td><?= countOf($services['charging']['sessions'], 'finished session', 'finished sessions') ?> · <?= h(minutesText($services['charging']['minutes'])) ?></td>
                        <td class="num"><?= h(bdt(sumMoney([$services['charging']], 'charges'))) ?></td></tr>
                    <tr><th scope="row">Battery swaps</th>
                        <td><?= countOf($services['swaps']['swaps'], 'swap', 'swaps') ?></td>
                        <td class="num"><?= h(bdt(sumMoney([$services['swaps']], 'charges'))) ?></td></tr>
                </tbody>
                <tfoot><tr><th scope="row" colspan="2">Total service charges</th><td class="num"><?= h(bdt($serviceCharges)) ?></td></tr></tfoot>
            </table>
            <p class="muted">Repair jobs are counted by the day they were opened or booked. Charging counts sessions that ended in the period, swaps by swap time.</p>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
