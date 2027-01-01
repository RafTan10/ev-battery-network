<?php
// #30 Low-stock alert panel for a signed-in operator. Set $operatorId before
// including. Shows nothing when every stocked model is above its threshold.
require_once __DIR__ . '/../queries/low-stock.php';

try {
    $lowStock = lowStockForOperator($operatorId);
} catch (Throwable $exception) {
    $lowStock = [];
}
?>
<?php if ($lowStock): ?>
    <section class="panel low-stock" role="status" aria-labelledby="low-stock-title">
        <h2 id="low-stock-title">Low stock: <?= count($lowStock) ?> model<?= count($lowStock) === 1 ? '' : 's' ?></h2>
        <ul>
            <?php foreach ($lowStock as $item): ?>
                <li>
                    <strong><?= h($item['model_number']) ?></strong>
                    <span>(<?= h($item['brand_name'] ?? 'Local') ?>)</span>
                    <?= (int) $item['quantity_on_hand'] === 0
                        ? '<span class="out">Out of stock</span>'
                        : (int) $item['quantity_on_hand'] . ' left' ?>
                    · alert at <?= (int) $item['low_stock_threshold'] ?> or fewer
                </li>
            <?php endforeach; ?>
        </ul>
        <a href="/inventory.php">Update stock</a>
    </section>
<?php endif; ?>
