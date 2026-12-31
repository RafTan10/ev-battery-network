<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/local-batteries.php';

// Read and check the posted model. Decimal columns stay exact strings.
function localModelInput(): array
{
    $number = trim(preg_replace('/\s+/u', ' ', postValue('model_number')));
    if ($number === '' || mb_strlen($number, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Enter a model number of up to 100 characters.');
    }
    $chemistry = trim(preg_replace('/\s+/u', ' ', postValue('chemistry')));
    if ($chemistry === '' || mb_strlen($chemistry, 'UTF-8') > 80) {
        throw new InvalidArgumentException('Enter the chemistry, for example Lead-acid or Li-ion (up to 80 characters).');
    }
    $voltage = decimalValue(postValue('voltage_v'), 6);
    $capacity = decimalValue(postValue('capacity_ah'), 7);
    if ($voltage === null || $capacity === null || (float) $voltage <= 0 || (float) $capacity <= 0) {
        throw new InvalidArgumentException('Voltage and capacity must be positive numbers with at most two decimals.');
    }
    $price = decimalValue(postValue('list_price'), 10);
    if ($price === null) {
        throw new InvalidArgumentException('Enter a list price from 0.00 to 9999999999.99.');
    }
    $warranty = postValue('warranty_months');
    if (!ctype_digit($warranty) || (int) $warranty > 65535) {
        throw new InvalidArgumentException('Enter the warranty in whole months (0 or more).');
    }
    return ['model_number' => $number, 'chemistry' => $chemistry, 'voltage_v' => $voltage,
            'capacity_ah' => $capacity, 'list_price' => $price, 'warranty_months' => (int) $warranty];
}

// Optional first stock row. Both fields blank means "add to the catalog only".
function firstStockInput(): ?array
{
    $quantity = trim(postValue('quantity_on_hand'));
    $threshold = trim(postValue('low_stock_threshold'));
    if ($quantity === '' && $threshold === '') {
        return null;
    }
    if (!ctype_digit($quantity) || !ctype_digit($threshold) || (int) $quantity > 4294967295 || (int) $threshold > 4294967295) {
        throw new InvalidArgumentException('Enter whole numbers for both quantity and low-stock threshold, or leave both blank.');
    }
    return [(int) $quantity, (int) $threshold];
}

$error = '';
$draft = ['model_number' => '', 'voltage_v' => '', 'capacity_ah' => '', 'chemistry' => '',
          'list_price' => '', 'warranty_months' => '', 'quantity_on_hand' => '', 'low_stock_threshold' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/local-batteries.php');
    foreach (array_keys($draft) as $field) $draft[$field] = postValue($field);
    try {
        if (postValue('action') !== 'add') {
            throw new InvalidArgumentException('Choose an action.');
        }
        $model = localModelInput();
        addLocalModel($operatorId, $model, firstStockInput());
        flash('success', 'Local model ' . $model['model_number'] . ' added.');
        redirectTo('/local-batteries.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Local model failed with code ' . $exception->getCode());
        $error = 'The battery model could not be saved. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $isLocal = $verified && $shop['shop_type'] === 'Local';
    $models = $isLocal ? localModelsByShop((int) $shop['shop_id']) : [];
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Local battery models could not be loaded. Please try again.');
}

$pageTitle = 'Local battery models';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Local battery models</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · Unbranded batteries are labelled "Local" for customers.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php elseif (!$isLocal): ?>
        <p class="panel">Only local shops can add local battery models. Your official shop stocks models from its brand's catalog on the <a href="/inventory.php">inventory page</a>.</p>
    <?php else: ?>
        <section class="panel" aria-labelledby="add-title">
            <h2 id="add-title">Add a local model</h2>
            <form method="post" class="field-row">
                <?= csrfField() ?><?= formOnceField() ?>
                <input type="hidden" name="action" value="add">
                <label>Model number<input name="model_number" maxlength="100" value="<?= h($draft['model_number']) ?>" required></label>
                <label>Voltage (V)<input name="voltage_v" inputmode="decimal" pattern="[0-9]{1,6}(\.[0-9]{1,2})?" value="<?= h($draft['voltage_v']) ?>" required></label>
                <label>Capacity (Ah)<input name="capacity_ah" inputmode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" value="<?= h($draft['capacity_ah']) ?>" required></label>
                <label>Chemistry<input name="chemistry" maxlength="80" placeholder="Lead-acid" value="<?= h($draft['chemistry']) ?>" required></label>
                <label>List price (BDT)<input name="list_price" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="<?= h($draft['list_price']) ?>" required></label>
                <label>Warranty (months)<input name="warranty_months" type="number" min="0" max="65535" value="<?= h($draft['warranty_months']) ?>" required></label>
                <label>Units in stock (optional)<input name="quantity_on_hand" type="number" min="0" value="<?= h($draft['quantity_on_hand']) ?>"></label>
                <label>Low-stock alert at (optional)<input name="low_stock_threshold" type="number" min="0" value="<?= h($draft['low_stock_threshold']) ?>"></label>
                <div class="button-row"><button class="primary" type="submit">Add model</button></div>
            </form>
            <p>Fill in both stock fields to list it in your inventory now, or leave them blank and add stock later.</p>
        </section>

        <section class="panel" aria-labelledby="models-title">
            <h2 id="models-title">Models your shop created (<?= count($models) ?>)</h2>
            <?php if (!$models): ?>
                <p>No local models yet.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table stacked">
                        <thead><tr><th scope="col">Model</th><th scope="col">Specification</th><th scope="col">Warranty</th>
                            <th scope="col" class="num">List price</th><th scope="col" class="num">Your stock</th></tr></thead>
                        <tbody>
                            <?php foreach ($models as $model): ?>
                                <tr>
                                    <th scope="row" data-label="Model"><span><?= h($model['model_number']) ?> <span class="status none"><?= h($model['origin_label']) ?></span></span></th>
                                    <td data-label="Specification"><?= (float) $model['voltage_v'] ?> V · <?= (float) $model['capacity_ah'] ?> Ah · <?= h($model['chemistry']) ?></td>
                                    <td data-label="Warranty"><?= (int) $model['warranty_months'] ?> months</td>
                                    <td class="num" data-label="List price"><?= h(bdt($model['list_price'])) ?></td>
                                    <td class="num" data-label="Your stock"><?= $model['quantity_on_hand'] === null ? 'Not listed' : (int) $model['quantity_on_hand'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p>Any local shop can stock these models from its inventory page.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
