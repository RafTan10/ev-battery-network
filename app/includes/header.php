<?php require_once __DIR__ . '/../auth.php'; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle ?? 'Home', ENT_QUOTES, 'UTF-8') ?> | EV Battery Network</title>
    <link rel="icon" href="/assets/images/network.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/css/base.css">
    <?php if (($activePage ?? '') === 'map'): ?>
        <link rel="stylesheet" href="/assets/css/map.css">
        <script defer src="/assets/js/map.js"></script>
    <?php endif; ?>
    <link rel="stylesheet" href="/assets/css/account.css">
    <?php if (($activePage ?? '') === 'operator'): ?>
        <link rel="stylesheet" href="/assets/css/operator.css">
    <?php endif; ?>
    <?php foreach ($pageStyles ?? [] as $style): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($style, ENT_QUOTES, 'UTF-8') ?>">
    <?php endforeach; ?>
    <script defer src="/assets/js/base.js"></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header">
    <a class="brand" href="/">
        <img src="/assets/images/network.svg" width="34" height="40" alt="">
        <span>EV Battery Network</span>
    </a>
    <nav aria-label="Main">
        <a href="/" <?= ($activePage ?? '') === 'map' ? 'aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 5l6-2 6 2 6-2v16l-6 2-6-2-6 2zM9 3v16m6-14v16"/>
            </svg>
            Shop map
        </a>
        <a href="/batteries.php" <?= ($activePage ?? '') === 'batteries' ? 'aria-current="page"' : '' ?>>Batteries</a>
        <button type="button" id="about-button" aria-haspopup="dialog" aria-controls="about">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v1"/>
            </svg>
            About
        </button>
        <?php if (isset($_SESSION['user_id'])): ?>
            <a href="/dashboard.php" <?= ($activePage ?? '') === 'dashboard' ? 'aria-current="page"' : '' ?>>Dashboard</a>
            <form method="post" action="/logout.php"><?= csrfField() ?><button>Log out</button></form>
        <?php else: ?>
            <a href="/register.php" <?= ($activePage ?? '') === 'register' ? 'aria-current="page"' : '' ?>>Register</a>
            <a href="/login.php" <?= ($activePage ?? '') === 'login' ? 'aria-current="page"' : '' ?>>Log in</a>
        <?php endif; ?>
    </nav>
</header>
