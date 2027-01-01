<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/inventory.php';

function stockNumber(string $field): int
{
    $value = postValue($field);
    if (!ctype_digit($value) || (int) $value > 4294967295) {
        throw new InvalidArgumentException('Select a model and enter nonnegative whole numbers.');
    }
    return (int) $value;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    try {
        $action = postValue('action');
        if (!in_array($action, ['add', 'update'], true)) {
            throw new InvalidArgumentException('Choose Add or Save.');
        }
        saveStock($operatorId, stockNumber('battery_model_id'), stockNumber('quantity_on_hand'),
                  stockNumber('low_stock_threshold'), $action === 'add');
        $_SESSION['stock_saved'] = true;
        redirectTo('/inventory.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        $error = $exception->getCode() === 1062
            ? 'This model is already listed. Edit its quantity below.'
            : 'Stock could not be saved. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $listed = [];
    $available = [];
    foreach (inventoryModels($operatorId) as $model) {
        // NULL means this model has never been added. Zero is a real stock record.
        if ($model['quantity_on_hand'] === null) {
            $available[] = $model;
        } else {
            $listed[] = $model;
        }
    }
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Inventory could not be loaded. Please try again.');
}
$pageTitle = 'Battery inventory';
$activePage = 'operator';
$pageStyles = ['/assets/css/low-stock.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Battery inventory</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · <?= h($shop['shop_type'] ?? 'Pending') ?></p>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php require __DIR__ . '/../app/includes/low-stock-alert.php'; ?>
    <?php if (!empty($_SESSION['stock_saved'])): unset($_SESSION['stock_saved']); ?>
        <p class="success" role="status">Inventory saved.</p>
    <?php endif; ?>
    <?php if ($shop['verification_status'] !== 'verified'): ?>
        <p class="panel">You can manage inventory after an admin verifies your shop and assigns its type.</p>
    <?php else: ?>
        <section class="panel">
            <h2>Add a battery model</h2>
            <p><?= $shop['shop_type'] === 'Official' ? 'Only models from your official brand are eligible.' : 'You can stock any official or local model in the catalog.' ?></p>
            <?php if ($available): ?>
                <form class="stock-row" method="post" id="add-stock">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add">
                    <label class="model">Battery model
                        <select name="battery_model_id" required>
                            <option value="">Select a model</option>
                            <?php foreach ($available as $model): ?>
                                <option value="<?= $model['battery_model_id'] ?>"><?= h($model['model_number']) ?> · <?= h($model['brand_name'] ?? 'Local') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Quantity<input name="quantity_on_hand" type="number" min="0" max="4294967295" required></label>
                    <label>Low threshold<input name="low_stock_threshold" type="number" min="0" max="4294967295" value="2" required></label>
                    <button type="submit" class="primary">Add stock</button>
                </form>
            <?php else: ?>
                <p>All eligible models are already listed below.</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <h2>Current stock</h2>
            <p>Enter the total units on hand. Use zero for an out-of-stock model.</p>
            <?php if (!$listed): ?><p>No batteries listed yet.</p><?php endif; ?>
            <?php foreach ($listed as $model): ?>
                <form class="stock-row" method="post" id="stock-<?= $model['battery_model_id'] ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="battery_model_id" value="<?= $model['battery_model_id'] ?>">
                    <div class="model">
                        <strong><?= h($model['model_number']) ?></strong>
                        <small><?= h($model['brand_name'] ?? 'Local') ?> · <?= (float) $model['voltage_v'] ?> V · <?= (float) $model['capacity_ah'] ?> Ah</small>
                        <?php if ($model['quantity_on_hand'] > 0): ?>
                            <span class="in-stock">Available</span>
                        <?php else: ?>
                            <span class="sold-out">Out of stock</span>
                        <?php endif; ?>
                    </div>
                    <label>Quantity<input type="number" name="quantity_on_hand" value="<?= $model['quantity_on_hand'] ?>" min="0" max="4294967295" required></label>
                    <label>Low threshold<input type="number" name="low_stock_threshold" value="<?= $model['low_stock_threshold'] ?>" min="0" max="4294967295" required></label>
                    <button class="secondary" type="submit">Save</button>
                </form>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
