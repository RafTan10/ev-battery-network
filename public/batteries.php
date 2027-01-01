<?php
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/operator-tools.php';
require_once __DIR__ . '/../app/queries/batteries.php';
require_once __DIR__ . '/../app/queries/bikes.php';

// Read one GET filter as a string; arrays and other types count as absent.
function filterValue(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

$customerId = (isset($_SESSION['user_id']) && $_SESSION['role'] === 'customer') ? (int) $_SESSION['user_id'] : null;
$notice = '';
try {
    $options = batteryFilterOptions();
    $myBikes = $customerId ? customerBikes($customerId) : [];

    // Accept only values that appear in the dropdowns; ignore anything else.
    $filters = [];
    $brand = filterValue('brand');
    if ($brand === 'local') $filters['brand'] = 'local';
    elseif (in_array($brand, array_map('strval', array_column($options['brands'], 'brand_id')), true)) $filters['brand'] = (int) $brand;
    if (in_array(filterValue('origin'), ['Official', 'Local'], true)) $filters['origin'] = filterValue('origin');
    $q = mb_substr(filterValue('q'), 0, 100, 'UTF-8');
    if ($q !== '') $filters['q'] = $q;
    foreach (['voltage' => 'voltages', 'capacity' => 'capacities', 'chemistry' => 'chemistries'] as $key => $list) {
        if (filterValue($key) !== '' && in_array(filterValue($key), $options[$list], true)) $filters[$key] = filterValue($key);
    }
    $bike = null;
    if (filterValue('bike_id') !== '') {
        $bikeId = positiveId(filterValue('bike_id'));
        $bike = ($customerId && $bikeId) ? customerBikeModel($customerId, $bikeId) : null;
        if ($bike) $filters['bike_model_id'] = (int) $bike['bike_model_id'];
        else $notice = $customerId ? 'That bike is not on your list, so the fit filter was ignored.' : 'Log in as a customer to filter by your bike.';
    }

    $batteries = browseBatteries($filters);
    $stockedAt = shopsWithStock(array_map('intval', array_column($batteries, 'battery_model_id')));
} catch (Throwable $exception) {
    error_log('Battery browse failed with code ' . $exception->getCode());
    http_response_code(503);
    exit('Batteries could not be loaded. Please try again.');
}

function selected(string $key, string $value): string
{
    return filterValue($key) === $value ? 'selected' : '';
}

$pageTitle = 'Browse batteries';
$activePage = 'batteries';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css', '/assets/css/batteries.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops batteries">
    <h1>Browse batteries</h1>
    <p class="muted">Official batteries come from a brand's catalog. Local batteries are unbranded models added by local shops.</p>
    <?php if ($notice): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>

    <form method="get" class="panel filters" aria-label="Battery filters">
        <div class="field-row">
            <?php if ($customerId): ?>
                <label>Fits my bike
                    <select name="bike_id">
                        <option value="">Any bike</option>
                        <?php foreach ($myBikes as $mine): ?>
                            <option value="<?= (int) $mine['bike_id'] ?>" <?= selected('bike_id', (string) $mine['bike_id']) ?>><?= h($mine['plate_number'] . ' · ' . $mine['model_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label>Model number<input name="q" maxlength="100" value="<?= h($q) ?>" placeholder="e.g. RV-48"></label>
            <label>Brand
                <select name="brand">
                    <option value="">All brands</option>
                    <?php foreach ($options['brands'] as $b): ?><option value="<?= (int) $b['brand_id'] ?>" <?= selected('brand', (string) $b['brand_id']) ?>><?= h($b['brand_name']) ?></option><?php endforeach; ?>
                    <option value="local" <?= selected('brand', 'local') ?>>Local (unbranded)</option>
                </select>
            </label>
            <label>Official or local
                <select name="origin">
                    <option value="">Both</option>
                    <option value="Official" <?= selected('origin', 'Official') ?>>Official</option>
                    <option value="Local" <?= selected('origin', 'Local') ?>>Local</option>
                </select>
            </label>
            <label>Voltage
                <select name="voltage">
                    <option value="">Any</option>
                    <?php foreach ($options['voltages'] as $v): ?><option value="<?= h($v) ?>" <?= selected('voltage', $v) ?>><?= (float) $v ?> V</option><?php endforeach; ?>
                </select>
            </label>
            <label>Capacity
                <select name="capacity">
                    <option value="">Any</option>
                    <?php foreach ($options['capacities'] as $c): ?><option value="<?= h($c) ?>" <?= selected('capacity', $c) ?>><?= (float) $c ?> Ah</option><?php endforeach; ?>
                </select>
            </label>
            <label>Chemistry
                <select name="chemistry">
                    <option value="">Any</option>
                    <?php foreach ($options['chemistries'] as $c): ?><option value="<?= h($c) ?>" <?= selected('chemistry', $c) ?>><?= h($c) ?></option><?php endforeach; ?>
                </select>
            </label>
            <div class="button-row"><button class="primary" type="submit">Show batteries</button><a href="/batteries.php">Clear</a></div>
        </div>
        <?php if (!$customerId): ?>
            <p><a href="/login.php">Log in</a> as a customer and add your bike to see only batteries that fit it.</p>
        <?php elseif (!$myBikes): ?>
            <p><a href="/bikes.php">Add your bike</a> to see only batteries that fit it.</p>
        <?php endif; ?>
    </form>

    <h2 class="result-count"><?= count($batteries) ?> batter<?= count($batteries) === 1 ? 'y' : 'ies' ?><?= $bike ? ' that fit ' . h($bike['plate_number']) . ' (' . h($bike['model_name']) . ')' : '' ?></h2>
    <?php if (!$batteries): ?>
        <p class="panel">No batteries match these filters.<?= $bike ? ' The catalog may not list fitting batteries for this model yet.' : '' ?></p>
    <?php else: ?>
        <ul class="battery-list">
            <?php foreach ($batteries as $battery): $shops = $stockedAt[$battery['battery_model_id']] ?? []; ?>
                <li class="panel battery-card">
                    <div class="battery-head">
                        <h3><?= h($battery['model_number']) ?></h3>
                        <span class="status <?= $battery['origin_label'] === 'Official' ? 'done' : 'none' ?>"><?= h($battery['origin_label']) ?></span>
                        <span class="price"><?= h(bdt($battery['list_price'])) ?></span>
                    </div>
                    <p><?= $battery['brand_name'] ? h($battery['brand_name']) : 'Unbranded' ?> · <?= (float) $battery['voltage_v'] ?> V · <?= (float) $battery['capacity_ah'] ?> Ah · <?= h($battery['chemistry']) ?> · <?= (int) $battery['warranty_months'] ?>-month warranty</p>
                    <?php if (!$shops): ?>
                        <p class="stock none">Not in stock at any shop right now.</p>
                    <?php else: ?>
                        <p class="stock">In stock at
                            <?php foreach ($shops as $i => $shop): ?><?= $i ? ', ' : ' ' ?><a href="/shop.php?id=<?= (int) $shop['shop_id'] ?>"><?= h($shop['shop_name']) ?></a> (<?= h($shop['area']) ?>, <?= (int) $shop['quantity_on_hand'] ?>)<?php endforeach; ?>
                        </p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
