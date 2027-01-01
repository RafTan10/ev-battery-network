<?php
require_once __DIR__ . '/../app/auth.php';
requireLogin('admin');
require_once __DIR__ . '/../app/operator-tools.php';
require_once __DIR__ . '/../app/queries/catalog.php';

$error = '';
$editId = positiveId($_GET['edit'] ?? null);
$draft = ['brand_id' => '', 'model_number' => '', 'voltage_v' => '', 'capacity_ah' => '', 'chemistry' => '',
          'list_price' => '', 'warranty_months' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = postValue('action');
    $id = positiveId(postValue('id'));
    $back = $id !== null && $action !== 'delete' ? '/admin-batteries.php?edit=' . $id : '/admin-batteries.php';
    startOperatorPost($back);
    foreach (array_keys($draft) as $field) $draft[$field] = postValue($field);
    try {
        if ($action === 'add') {
            $brandId = positiveId(postValue('brand_id'));
            if ($brandId === null) throw new InvalidArgumentException('Choose a brand.');
            $spec = batterySpecInput();
            $newId = addOfficialBattery($brandId, $spec);
            flash('success', 'Battery ' . $spec['model_number'] . ' added. Now choose the bike models it fits.');
            redirectTo('/admin-batteries.php?edit=' . $newId);
        }
        if ($id === null) throw new InvalidArgumentException('That battery no longer exists.');
        $editId = $id;
        if ($action === 'update') {
            updateOfficialBattery($id, batterySpecInput());
            flash('success', 'Battery details saved.');
        } elseif ($action === 'fits') {
            // Checkbox values arrive as an array; keep only valid, distinct IDs.
            $chosen = $_POST['bike_model_id'] ?? [];
            $ids = [];
            foreach (is_array($chosen) ? $chosen : [] as $value) {
                $bikeModelId = positiveId(is_string($value) ? $value : null);
                if ($bikeModelId === null) throw new InvalidArgumentException('One of the chosen bike models is not valid.');
                $ids[$bikeModelId] = $bikeModelId;
            }
            $count = saveFits($id, array_values($ids));
            flash('success', "Fit list saved: $count bike model" . ($count === 1 ? '' : 's') . '.');
        } elseif ($action === 'delete') {
            deleteBattery($id);
            flash('success', 'Battery deleted.');
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo($back);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Battery catalog change failed with code ' . $exception->getCode());
        $error = 'The change could not be saved. Please try again.';
    }
}

try {
    $brands = catalogBrands();
    $batteries = catalogBatteries();
    $editing = $editId !== null ? catalogBattery($editId) : null;
    $choices = $editing ? fitChoices($editId) : [];
} catch (Throwable $exception) {
    http_response_code(503);
    exit('The battery catalog could not be loaded. Please try again.');
}
if ($editId !== null && !$editing) {
    http_response_code(404);
    $error = $error ?: 'That battery does not exist.';
}
// After a failed update, show what was typed; otherwise the stored values.
$form = $editing && !($error && postValue('action') === 'update') ? array_intersect_key($editing, $draft) : $draft;

$pageTitle = 'Battery catalog';
$activePage = 'admin';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';

function specFields(array $form): void
{ ?>
    <label>Model number<input name="model_number" maxlength="100" value="<?= h($form['model_number']) ?>" required></label>
    <label>Voltage (V)<input name="voltage_v" inputmode="decimal" pattern="[0-9]{1,6}(\.[0-9]{1,2})?" value="<?= h($form['voltage_v']) ?>" required></label>
    <label>Capacity (Ah)<input name="capacity_ah" inputmode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" value="<?= h($form['capacity_ah']) ?>" required></label>
    <label>Chemistry<input name="chemistry" maxlength="80" value="<?= h($form['chemistry']) ?>" required></label>
    <label>List price (BDT)<input name="list_price" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="<?= h($form['list_price']) ?>" required></label>
    <label>Warranty (months)<input name="warranty_months" type="number" min="0" max="65535" value="<?= h($form['warranty_months']) ?>" required></label>
<?php }
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Battery catalog</h1>
    <p class="muted">Official batteries, their prices and the bike models each battery fits. Bike models are managed under <a href="/admin-catalog.php">brands and bike models</a>.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if ($editing): $isOfficial = $editing['brand_id'] !== null; ?>
        <section class="panel" aria-labelledby="edit-title">
            <h2 id="edit-title"><?= h($editing['model_number']) ?> · <?= $isOfficial ? h($editing['brand_name']) : 'Local' ?></h2>
            <?php if ($isOfficial): ?>
                <form method="post" class="field-row">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?= (int) $editing['battery_model_id'] ?>">
                    <?php specFields($form); ?>
                    <div class="button-row"><button class="primary" type="submit">Save details</button><a href="/admin-batteries.php">Back to list</a></div>
                </form>
                <p>The brand is fixed. Changing the price does not change past orders, which keep their own price.</p>
            <?php else: ?>
                <p><?= (float) $editing['voltage_v'] ?> V · <?= (float) $editing['capacity_ah'] ?> Ah · <?= h($editing['chemistry']) ?> · <?= h(bdt($editing['list_price'])) ?>. Details of a local model belong to the shop that created it. You can set which bikes it fits. <a href="/admin-batteries.php">Back to list</a></p>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="fits-title">
            <h2 id="fits-title">Bike models this battery fits</h2>
            <?php if (!$choices): ?>
                <p>No <?= $isOfficial ? h($editing['brand_name']) . ' ' : '' ?>bike models exist yet. <a href="/admin-catalog.php">Add bike models</a> first.</p>
            <?php else: ?>
                <form method="post">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="fits">
                    <input type="hidden" name="id" value="<?= (int) $editing['battery_model_id'] ?>">
                    <fieldset class="fit-grid">
                        <legend><?= $isOfficial ? 'Only ' . h($editing['brand_name']) . ' bike models can be chosen.' : 'A local battery can fit any brand.' ?></legend>
                        <?php foreach ($choices as $choice): ?>
                            <label><input type="checkbox" name="bike_model_id[]" value="<?= (int) $choice['bike_model_id'] ?>" <?= $choice['fitted'] ? 'checked' : '' ?>> <?= h($choice['brand_name'] . ' · ' . $choice['model_name']) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <div class="button-row"><button class="primary" type="submit">Save fit list</button></div>
                </form>
            <?php endif; ?>
        </section>

        <section class="panel confirm" aria-labelledby="delete-title">
            <h2 id="delete-title">Delete this battery</h2>
            <p>Allowed only when no shop stocks it and no order or request uses it. Its fit list is deleted with it.</p>
            <form method="post" class="button-row">
                <?= csrfField() ?><?= formOnceField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $editing['battery_model_id'] ?>">
                <button class="danger" type="submit" data-confirm="Delete <?= h($editing['model_number']) ?>? This cannot be undone.">Delete battery</button>
            </form>
        </section>
    <?php else: ?>
        <section class="panel" aria-labelledby="add-title">
            <h2 id="add-title">Add an official battery</h2>
            <?php if (!$brands): ?>
                <p><a href="/admin-catalog.php">Add a brand</a> first.</p>
            <?php else: ?>
                <form method="post" class="field-row">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="add">
                    <label>Brand
                        <select name="brand_id" required>
                            <option value="">Choose</option>
                            <?php foreach ($brands as $brand): ?>
                                <option value="<?= (int) $brand['brand_id'] ?>" <?= (string) $brand['brand_id'] === $draft['brand_id'] ? 'selected' : '' ?>><?= h($brand['brand_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php specFields($draft); ?>
                    <div class="button-row"><button class="primary" type="submit">Add battery</button></div>
                </form>
                <p>Local unbranded batteries are added by local shops themselves.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="panel" aria-labelledby="list-title">
        <h2 id="list-title">All batteries (<?= count($batteries) ?>)</h2>
        <div class="table-scroll">
            <table class="data-table stacked">
                <thead><tr><th scope="col">Model</th><th scope="col">Brand</th><th scope="col">Specification</th>
                    <th scope="col" class="num">List price</th><th scope="col" class="num">Fits</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                    <?php foreach ($batteries as $battery): ?>
                        <tr>
                            <th scope="row" data-label="Model"><?= h($battery['model_number']) ?></th>
                            <td data-label="Brand"><?= $battery['brand_name'] === null ? 'Local · ' . h($battery['origin_shop']) : h($battery['brand_name']) ?></td>
                            <td data-label="Specification"><?= (float) $battery['voltage_v'] ?> V · <?= (float) $battery['capacity_ah'] ?> Ah · <?= h($battery['chemistry']) ?></td>
                            <td class="num" data-label="List price"><?= h(bdt($battery['list_price'])) ?></td>
                            <td class="num" data-label="Fits"><?= (int) $battery['fits'] ?> bike model<?= (int) $battery['fits'] === 1 ? '' : 's' ?></td>
                            <td class="actions" data-label="Edit"><a href="/admin-batteries.php?edit=<?= (int) $battery['battery_model_id'] ?>" aria-label="Edit <?= h($battery['model_number']) ?>"><?= $battery['brand_name'] === null ? 'Set fits' : 'Edit' ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
