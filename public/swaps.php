<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/swaps.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/swaps.php');
    try {
        if (postValue('action') !== 'swap') {
            throw new InvalidArgumentException('Choose an action.');
        }
        $done = recordSwap($operatorId, dhakaNow());
        flash('success', 'Swap #' . $done['activity_id'] . ' recorded. Fee ' . bdt($done['flat_fee']) . '.');
        redirectTo('/swaps.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Swap failed with code ' . $exception->getCode());
        $error = 'The swap could not be recorded. Please try again.';
    }
}

try {
    $now = dhakaNow();
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $shopId = (int) $shop['shop_id'];
    $rate = currentSwapRate(sqlTime($now));
    $offer = null;
    foreach ($verified ? serviceCatalogForShop($shopId) : [] as $service) {
        if ((int) $service['service_type_id'] === SERVICE_SWAP && $service['is_available'] !== null) $offer = $service;
    }
    $recent = $verified ? recentSwaps($shopId) : [];
    $today = $verified
        ? swapDayTotal($shopId, $now->format('Y-m-d 00:00:00'), $now->modify('+1 day')->format('Y-m-d 00:00:00'))
        : ['swaps' => 0, 'total' => '0.00'];
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Swaps could not be loaded. Please try again.');
}
$canSwap = $offer && $offer['is_available'] && $rate;

$pageTitle = 'Battery swaps';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Battery swaps</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · The swap fee is set by the network admin.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php else: ?>
        <section class="panel" aria-labelledby="swap-title">
            <h2 id="swap-title">Record a swap</h2>
            <?php if ($canSwap): ?>
                <p>Current fee <strong><?= h(bdt($rate['flat_fee'])) ?></strong> per swap, in force since <?= h(showTime($rate['effective_from'])) ?>.</p>
                <form method="post" class="button-row">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="swap">
                    <button class="primary" type="submit">Record swap</button>
                </form>
            <?php elseif (!$rate): ?>
                <p>No swap fee is in force yet. The admin needs to set one.</p>
            <?php else: ?>
                <p>Battery swap is <?= $offer ? 'temporarily unavailable' : 'not offered' ?> at your shop. <a href="/services.php">Turn it on under Services</a> to record swaps.</p>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="history-title">
            <h2 id="history-title">Today: <?= (int) $today['swaps'] ?> swap<?= (int) $today['swaps'] === 1 ? '' : 's' ?> · <?= h(bdt($today['total'])) ?></h2>
            <?php if (!$recent): ?>
                <p>No swaps recorded yet.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead><tr><th scope="col">Swap</th><th scope="col">Time</th><th scope="col" class="num">Fee</th></tr></thead>
                        <tbody>
                            <?php foreach ($recent as $swap): ?>
                                <tr>
                                    <td>#<?= (int) $swap['activity_id'] ?></td>
                                    <td><?= h(showTime($swap['swapped_at'])) ?></td>
                                    <td class="num"><?= h(bdt($swap['flat_fee'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p>Each swap keeps the fee that was in force at its time, even if the admin changes the fee later.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
