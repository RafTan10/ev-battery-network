<?php
require_once __DIR__ . '/../app/auth.php';
requireLogin();
$role = $_SESSION['role'];
$titles = ['customer' => 'Customer dashboard', 'shop_operator' => 'Shop operator dashboard', 'admin' => 'Admin dashboard'];
$pageTitle = $titles[$role];
$activePage = 'dashboard';
if ($role === 'shop_operator') {
    $operatorId = $_SESSION['user_id'];
    $pageStyles = ['/assets/css/low-stock.css'];
}
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace">
    <h1><?= $pageTitle ?></h1>
    <?php if ($role === 'shop_operator') require __DIR__ . '/../app/includes/low-stock-alert.php'; ?>
    <section class="panel home-panel">
        <img src="/assets/images/storefront.svg" width="152" alt="">
        <div>
            <?php if ($role === 'customer'): ?>
                <h2>Find a nearby shop</h2>
                <p>Choose a location to see verified shops in order of distance.</p>
                <a class="secondary" href="/bikes.php">My bikes</a>
                <a class="secondary" href="/batteries.php">Browse batteries</a>
                <a class="secondary" href="/orders.php">My orders</a>
                <a class="secondary" href="/emergency.php">Emergency help</a>
                <a class="secondary" href="/bookings.php">Book a service</a>
                <a class="secondary" href="/history.php">My history</a>
            <?php elseif ($role === 'shop_operator'): ?>
                <h2>My shop</h2>
                <p>Manage shop information, opening hours, stock, staff, services and walk-in work.</p>
                <a class="primary" href="/profile.php">Edit shop profile</a>
                <a class="secondary" href="/inventory.php">Battery inventory</a>
                <a class="secondary" href="/employees.php">Employees</a>
                <a class="secondary" href="/services.php">Services</a>
                <a class="secondary" href="/charging.php">Charging</a>
                <a class="secondary" href="/jobs.php">Service jobs</a>
                <a class="secondary" href="/swaps.php">Battery swaps</a>
                <a class="secondary" href="/local-batteries.php">Local batteries</a>
                <a class="secondary" href="/shop-orders.php">Battery orders</a>
                <a class="secondary" href="/counter-sale.php">Counter sale</a>
                <a class="secondary" href="/shop-emergencies.php">Emergency requests</a>
                <a class="secondary" href="/shop-reports.php">Reports</a>
            <?php else: ?>
                <h2>Network directory</h2>
                <p>Review the public map, approve new shops, manage the catalog and set the network swap charge.</p>
                <a class="secondary" href="/admin-shops.php">Verify shops</a>
                <a class="secondary" href="/swap-rates.php">Swap charge</a>
                <a class="secondary" href="/admin-catalog.php">Brands and bike models</a>
                <a class="secondary" href="/admin-batteries.php">Battery catalog</a>
                <a class="secondary" href="/admin-reports.php">Platform reports</a>
            <?php endif; ?>
            <?php if ($role !== 'shop_operator'): ?>
                <a class="primary" href="/">Open shop map</a>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
