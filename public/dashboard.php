<?php
require_once __DIR__ . '/../app/auth.php';
requireLogin();
$role = $_SESSION['role'];
$titles = ['customer' => 'Customer dashboard', 'shop_operator' => 'Shop operator dashboard', 'admin' => 'Admin dashboard'];
$pageTitle = $titles[$role];
$activePage = 'dashboard';
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace">
    <h1><?= $pageTitle ?></h1>
    <section class="panel home-panel">
        <img src="/assets/images/storefront.svg" width="152" alt="">
        <div>
            <?php if ($role === 'customer'): ?>
                <h2>Find a nearby shop</h2>
                <p>Choose a location to see verified shops in order of distance.</p>
            <?php elseif ($role === 'shop_operator'): ?>
                <h2>My shop</h2>
                <p>Manage shop information, opening hours, stock, staff, services and walk-in work.</p>
                <a class="primary" href="/profile.php">Edit shop profile</a>
                <a class="secondary" href="/inventory.php">Battery inventory</a>
                <a class="secondary" href="/employees.php">Employees</a>
                <a class="secondary" href="/services.php">Services</a>
                <a class="secondary" href="/charging.php">Charging</a>
                <a class="secondary" href="/jobs.php">Service jobs</a>
            <?php else: ?>
                <h2>Network directory</h2>
                <p>Review the public map of verified official and local shops.</p>
            <?php endif; ?>
            <?php if ($role !== 'shop_operator'): ?>
                <a class="primary" href="/">Open shop map</a>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
