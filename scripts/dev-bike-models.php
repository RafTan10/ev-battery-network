<?php
// Optional development fixture for #19. The baseline seed has no bike models,
// so a repair form has nothing to choose from. This adds four fictional models
// under the two seeded brands. It is safe to run more than once: the
// UNIQUE (brand_id, model_name) key turns a repeat into a no-op.
// Usage: php scripts/dev-bike-models.php --apply
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../app/db.php';

$models = [
    ['Rivo Volt', 'Volt City S1'],
    ['Rivo Volt', 'Volt Cargo 60'],
    ['Nobin EV', 'Nobin Swift'],
    ['Nobin EV', 'Nobin Metro X'],
];

$db = db();
$name = $db->query('SELECT DATABASE()')->fetch_row()[0];
if (!in_array('--apply', $argv, true)) {
    echo "Would add up to " . count($models) . " fictional bike models to database '$name'.\n";
    echo "Run again with --apply on your local development database.\n";
    exit(0);
}

// Brands are found by name, so the script never invents brand IDs.
$insert = $db->prepare('INSERT INTO bike_model (brand_id, model_name)
                        SELECT brand_id, ? FROM brand WHERE brand_name = ?
                        ON DUPLICATE KEY UPDATE model_name = model_name');
$added = 0;
foreach ($models as [$brand, $model]) {
    $insert->bind_param('ss', $model, $brand);
    $insert->execute();
    if ($insert->affected_rows === 1) {
        $added++;
    }
}
$total = $db->query('SELECT COUNT(*) FROM bike_model')->fetch_row()[0];
echo "Database '$name': added $added bike models. $total bike models in total.\n";
