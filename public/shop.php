<?php
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/operator-tools.php';
require_once __DIR__ . '/../app/queries/shop-details.php';

$days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$pageStyles = ['/assets/css/shop.css'];
$activePage = 'shop';

function shopProblem(int $status, string $title, string $message): void
{
    global $pageStyles, $activePage;
    http_response_code($status);
    $pageTitle = $title;
    require __DIR__ . '/../app/includes/header.php';
    echo '<main id="main" class="workspace shop-details"><a href="/">← Back to shop map</a>'
       . '<section class="panel"><h1>' . h($title) . '</h1><p>' . h($message) . '</p></section></main>';
    require __DIR__ . '/../app/includes/footer.php';
    exit;
}

$shopId = positiveId($_GET['id'] ?? null);
if ($shopId === null) {
    shopProblem(400, 'Invalid shop link', 'Open a shop from the map or list to see its details.');
}

try {
    $shop = publicShop($shopId);
    if ($shop) {
        $hours = openingHours($shopId);
        $services = serviceCatalogForShop($shopId);
        $swapRate = currentSwapRate(sqlTime(dhakaNow()));
        $stock = shopStock($shopId);
    }
} catch (Throwable $exception) {
    error_log('Shop details failed with code ' . $exception->getCode());
    shopProblem(503, 'Shop details unavailable', 'The shop could not be loaded. Please try again.');
}
if (!$shop) {
    // Pending and unknown shops share this response.
    shopProblem(404, 'Shop not found', 'This shop is not in the verified directory.');
}

$offered = array_filter($services, fn($row) => $row['is_available'] !== null);
$notOffered = array_column(array_filter($services, fn($row) => $row['is_available'] === null), 'service_name');
$pageTitle = $shop['shop_name'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace shop-details">
    <a href="/">← Back to shop map</a>
    <section class="panel shop-summary">
        <img src="/assets/images/<?= $shop['shop_type'] === 'Official' ? 'official' : 'local' ?>.svg" width="44" alt="">
        <div>
            <h1><?= h($shop['shop_name']) ?></h1>
            <p class="shop-type">
                <?= $shop['shop_type'] === 'Official'
                    ? 'Official ' . h($shop['brand_name']) . ' shop · Services ' . h($shop['brand_name']) . ' bikes only'
                    : 'Local shop · Services all brands' ?>
            </p>
            <p><?= h($shop['street_address']) ?>, <?= h($shop['area']) ?>, Dhaka</p>
        </div>
    </section>

    <div class="detail-grid">
        <section class="panel" aria-labelledby="hours-title">
            <h2 id="hours-title">Opening hours</h2>
            <dl class="hours">
                <?php foreach ($days as $day => $name): ?>
                    <dt><?= $name ?></dt>
                    <dd>
                        <?php if ($hours[$day] === ''): ?>
                            <span class="closed">Closed</span>
                        <?php else: foreach (explode(', ', $hours[$day]) as $shift): ?>
                            <span><?= h(str_replace('-', '–', $shift)) ?></span>
                        <?php endforeach; endif; ?>
                    </dd>
                <?php endforeach; ?>
            </dl>
            <p>Times are local Dhaka time.</p>
        </section>

        <section class="panel" aria-labelledby="services-title">
            <h2 id="services-title">Services and rates</h2>
            <?php if (!$offered): ?>
                <p>This shop has not listed any services yet.</p>
            <?php else: ?>
                <ul class="service-list">
                    <?php foreach ($offered as $service): ?>
                        <li>
                            <span>
                                <strong><?= h($service['service_name']) ?></strong>
                                <?php if (!$service['is_available']): ?>
                                    <span class="badge off">Temporarily unavailable</span>
                                <?php endif; ?>
                            </span>
                            <span class="price">
                                <?php if ((int) $service['service_type_id'] === SERVICE_SWAP): ?>
                                    <?= $swapRate ? h(bdt($swapRate['flat_fee'])) . ' per swap' : 'Rate unavailable' ?>
                                <?php elseif ($service['service_rate'] === null): ?>
                                    Rate unavailable
                                <?php elseif ((int) $service['service_type_id'] === SERVICE_CHARGING): ?>
                                    <?= h(bdt($service['service_rate'])) ?> per hour
                                <?php else: ?>
                                    <?= h(bdt($service['service_rate'])) ?>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($notOffered): ?>
                <p>Not offered here: <?= h(implode(', ', $notOffered)) ?>.</p>
            <?php endif; ?>
            <?php $repair = array_filter($offered, fn($row) => (int) $row['service_type_id'] === SERVICE_REPAIR && $row['is_available']); ?>
            <?php if ($repair && ($_SESSION['role'] ?? null) === 'customer'): ?>
                <p class="order-link"><a class="secondary" href="/bookings.php?shop=<?= (int) $shop['shop_id'] ?>">Book servicing or repair</a></p>
            <?php endif; ?>
        </section>
    </div>

    <section class="panel" aria-labelledby="stock-title">
        <h2 id="stock-title">Batteries in stock</h2>
        <?php if ($stock): ?>
            <p class="order-link">
                <?php if (($_SESSION['role'] ?? null) === 'customer'): ?>
                    <a class="primary" href="/order.php?shop=<?= (int) $shop['shop_id'] ?>">Order batteries from this shop</a>
                <?php elseif (!isset($_SESSION['user_id'])): ?>
                    <a href="/login.php">Log in as a customer</a> to order for pickup or delivery.
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if (!$stock): ?>
            <p>This shop has not listed any batteries yet.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="stock-table">
                    <thead>
                        <tr><th scope="col">Model</th><th scope="col">Origin</th><th scope="col">Specification</th>
                            <th scope="col" class="num">List price</th><th scope="col" class="num">Units</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stock as $battery): ?>
                            <tr<?= (int) $battery['quantity_on_hand'] === 0 ? ' class="sold"' : '' ?>>
                                <th scope="row"><?= h($battery['model_number']) ?></th>
                                <td><?= h($battery['origin_label']) ?><?= $battery['brand_name'] ? ' · ' . h($battery['brand_name']) : '' ?></td>
                                <td><?= (float) $battery['voltage_v'] ?> V · <?= (float) $battery['capacity_ah'] ?> Ah · <?= h($battery['chemistry']) ?></td>
                                <td class="num"><?= h(bdt($battery['list_price'])) ?></td>
                                <td class="num">
                                    <?= (int) $battery['quantity_on_hand'] === 0
                                        ? '<span class="badge off">Out of stock</span>'
                                        : (int) $battery['quantity_on_hand'] . '<span class="unit-word"> in stock</span>' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p>Catalog list prices. Ask the shop to confirm availability before visiting.</p>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
