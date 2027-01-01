<?php
require_once __DIR__ . '/../app/auth.php';
requireLogin('admin');
require_once __DIR__ . '/../app/queries/reports.php';

const REQUEST_STATUS_NAMES = [
    'pending' => 'Waiting', 'accepted' => 'Accepted', 'dispatched' => 'Mechanic on the way',
    'out_for_delivery' => 'Battery on the way', 'delivered' => 'Delivered', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
];

$range = reportRange($_GET, dhakaNow());
try {
    $counts = networkCounts();
    $payments = paymentSummary(null, $range);
    $sales = salesSummary(null, $range);
    $best = bestSellers(null, $range);
    $services = serviceSummary(null, $range);
    $shops = shopLeaderboard($range);
    $areas = busiestAreas($range);
    $emergencies = emergencyStatusSummary($range);
} catch (Throwable $exception) {
    error_log('Platform report failed with code ' . $exception->getCode());
    http_response_code(503);
    exit('The report could not be loaded. Please try again.');
}
$settled = sumMoney(array_filter($payments, fn($r) => $r['payment_status'] === 'settled'), 'amount');
$serviceCharges = sumMoney([['v' => $services['jobs']['charges']], ['v' => $services['charging']['charges']], ['v' => $services['swaps']['charges']]], 'v');
$byMethod = [];
foreach ($payments as $row) {
    if ($row['payment_status'] === 'settled') $byMethod[] = $row;
}

$pageTitle = 'Platform reports';
$activePage = 'dashboard';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css', '/assets/css/reports.css'];
$reportPage = '/admin-reports.php';
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Platform reports</h1>
    <p class="muted">Whole network · <?= h($range['label']) ?> (Dhaka time)</p>
    <?php require __DIR__ . '/../app/includes/report-range.php'; ?>

    <dl class="report-tiles">
        <div><dt>Settled payments</dt><dd><?= h(bdt($settled)) ?><small>Across all shops</small></dd></div>
        <div><dt>Battery sales</dt><dd><?= (int) array_sum(array_column($sales, 'sales')) ?><small><?= countOf(array_sum(array_column($sales, 'units')), 'unit', 'units') ?> · <?= h(bdt(sumMoney($sales, 'value'))) ?></small></dd></div>
        <div><dt>Service charges</dt><dd><?= h(bdt($serviceCharges)) ?><small>Jobs, charging and swaps</small></dd></div>
        <div><dt>Emergency requests</dt><dd><?= (int) array_sum(array_column($emergencies, 'requests')) ?><small>Sent in this period</small></dd></div>
        <div><dt>Shops</dt><dd><?= (int) $counts['verified_shops'] ?><small><?= (int) $counts['pending_shops'] ?> waiting for <a href="/admin-shops.php">verification</a></small></dd></div>
        <div><dt>Customers</dt><dd><?= (int) $counts['customers'] ?><small><?= countOf($counts['bikes'], 'bike', 'bikes') ?> recorded</small></dd></div>
    </dl>

    <section class="panel" aria-labelledby="shops-title">
        <h2 id="shops-title">Shops</h2>
        <div class="table-scroll">
            <table class="data-table stacked">
                <thead><tr><th scope="col">Shop</th><th scope="col">Area</th><th scope="col">Type</th><th scope="col" class="num">Settled payments</th>
                    <th scope="col" class="num">Sales</th><th scope="col" class="num">Repairs</th><th scope="col" class="num">Charging</th><th scope="col" class="num">Swaps</th></tr></thead>
                <tbody>
                    <?php foreach ($shops as $row): ?>
                        <tr>
                            <th scope="row" data-label="Shop"><a href="/shop.php?id=<?= (int) $row['shop_id'] ?>"><?= h($row['shop_name']) ?></a></th>
                            <td data-label="Area"><?= h($row['area']) ?></td>
                            <td data-label="Type"><?= h($row['shop_type']) ?></td>
                            <td class="num" data-label="Settled payments"><?= h(bdt($row['revenue'])) ?></td>
                            <td class="num" data-label="Sales"><?= (int) $row['sales'] ?></td>
                            <td class="num" data-label="Repairs"><?= (int) $row['jobs'] ?></td>
                            <td class="num" data-label="Charging"><?= (int) $row['charging'] ?></td>
                            <td class="num" data-label="Swaps"><?= (int) $row['swaps'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot><tr><th scope="row" colspan="3">All shops</th><td class="num"><?= h(bdt(sumMoney($shops, 'revenue'))) ?></td>
                    <td class="num"><?= (int) array_sum(array_column($shops, 'sales')) ?></td><td class="num"><?= (int) array_sum(array_column($shops, 'jobs')) ?></td>
                    <td class="num"><?= (int) array_sum(array_column($shops, 'charging')) ?></td><td class="num"><?= (int) array_sum(array_column($shops, 'swaps')) ?></td></tr></tfoot>
            </table>
        </div>
        <p class="muted">Sales, completed repairs, finished charging sessions and swaps in the period.</p>
    </section>

    <div class="report-grid">
        <section class="panel" aria-labelledby="areas-title">
            <h2 id="areas-title">Busiest areas</h2>
            <?php if (!$areas): ?>
                <p>No completed transactions in this period.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead><tr><th scope="col">Area</th><th scope="col" class="num">Completed transactions</th></tr></thead>
                    <tbody>
                        <?php foreach ($areas as $row): ?>
                            <tr><th scope="row"><?= h($row['area']) ?></th><td class="num"><?= (int) $row['transactions'] ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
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

        <section class="panel" aria-labelledby="pay-title">
            <h2 id="pay-title">Settled payments by method</h2>
            <?php if (!$byMethod): ?>
                <p>No settled payments in this period.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead><tr><th scope="col">Method</th><th scope="col" class="num">Payments</th><th scope="col" class="num">Amount</th></tr></thead>
                    <tbody>
                        <?php foreach ($byMethod as $row): ?>
                            <tr><th scope="row"><?= h($row['payment_method']) ?></th><td class="num"><?= (int) $row['payments'] ?></td><td class="num"><?= h(bdt($row['amount'])) ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="em-title">
            <h2 id="em-title">Emergency requests</h2>
            <?php if (!$emergencies): ?>
                <p>No emergency requests in this period.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead><tr><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="num">Requests</th></tr></thead>
                    <tbody>
                        <?php foreach ($emergencies as $row): ?>
                            <tr><th scope="row"><?= $row['request_type'] === 'battery_delivery' ? 'Battery delivery' : 'Mechanic visit' ?></th>
                                <td><?= h(REQUEST_STATUS_NAMES[$row['request_status']]) ?></td><td class="num"><?= (int) $row['requests'] ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </div>

    <section class="panel" aria-labelledby="svc-title">
        <h2 id="svc-title">Services across the network</h2>
        <table class="data-table">
            <thead><tr><th scope="col">Service</th><th scope="col">Activity</th><th scope="col" class="num">Charges</th></tr></thead>
            <tbody>
                <tr><th scope="row">Servicing and repair</th>
                    <td><?= (int) $services['jobs']['completed'] ?> completed · <?= (int) $services['jobs']['current'] ?> open or booked · <?= (int) $services['jobs']['booked_online'] ?> booked by customers</td>
                    <td class="num"><?= h(bdt(sumMoney([$services['jobs']], 'charges'))) ?></td></tr>
                <tr><th scope="row">Charging</th>
                    <td><?= countOf($services['charging']['sessions'], 'finished session', 'finished sessions') ?> · <?= h(minutesText($services['charging']['minutes'])) ?></td>
                    <td class="num"><?= h(bdt(sumMoney([$services['charging']], 'charges'))) ?></td></tr>
                <tr><th scope="row">Battery swaps</th><td><?= countOf($services['swaps']['swaps'], 'swap', 'swaps') ?></td>
                    <td class="num"><?= h(bdt(sumMoney([$services['swaps']], 'charges'))) ?></td></tr>
            </tbody>
        </table>
        <p class="muted"><?= (int) $counts['low_stock_rows'] ?> stock row<?= (int) $counts['low_stock_rows'] === 1 ? ' is' : 's are' ?> at or below the low-stock threshold right now. <?= countOf($counts['battery_models'], 'battery model is', 'battery models are') ?> in the catalog.</p>
    </section>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
