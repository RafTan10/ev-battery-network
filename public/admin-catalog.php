<?php
require_once __DIR__ . '/../app/auth.php';
requireLogin('admin');
require_once __DIR__ . '/../app/operator-tools.php';
require_once __DIR__ . '/../app/queries/catalog.php';

function catalogName(string $field, int $limit, string $label): string
{
    $name = trim(preg_replace('/\s+/u', ' ', postValue($field)));
    if ($name === '' || mb_strlen($name, 'UTF-8') > $limit) {
        throw new InvalidArgumentException("Enter a $label of up to $limit characters.");
    }
    return $name;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/admin-catalog.php');
    try {
        $action = postValue('action');
        $id = positiveId(postValue('id'));
        switch ($action) {
            case 'add_brand':
                $name = catalogName('name', 120, 'brand name');
                saveBrand(null, $name);
                flash('success', "Brand $name added.");
                break;
            case 'rename_brand':
                if ($id === null) throw new InvalidArgumentException('That brand no longer exists.');
                saveBrand($id, catalogName('name', 120, 'brand name'));
                flash('success', 'Brand renamed.');
                break;
            case 'delete_brand':
                if ($id === null) throw new InvalidArgumentException('That brand no longer exists.');
                deleteBrand($id);
                flash('success', 'Brand deleted.');
                break;
            case 'add_bike':
                $brandId = positiveId(postValue('brand_id'));
                if ($brandId === null) throw new InvalidArgumentException('Choose a brand for the bike model.');
                $name = catalogName('name', 120, 'bike model name');
                saveBikeModel(null, $brandId, $name);
                flash('success', "Bike model $name added.");
                break;
            case 'rename_bike':
                if ($id === null) throw new InvalidArgumentException('That bike model no longer exists.');
                saveBikeModel($id, null, catalogName('name', 120, 'bike model name'));
                flash('success', 'Bike model renamed.');
                break;
            case 'delete_bike':
                if ($id === null) throw new InvalidArgumentException('That bike model no longer exists.');
                deleteBikeModel($id);
                flash('success', 'Bike model deleted.');
                break;
            default:
                throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/admin-catalog.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Catalog change failed with code ' . $exception->getCode());
        $error = 'The change could not be saved. Please try again.';
    }
}

try {
    $brands = catalogBrands();
    $bikeModels = catalogBikeModels();
} catch (Throwable $exception) {
    http_response_code(503);
    exit('The catalog could not be loaded. Please try again.');
}

$pageTitle = 'Brands and bike models';
$activePage = 'admin';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Brands and bike models</h1>
    <p class="muted">Batteries and which bikes they fit are on the <a href="/admin-batteries.php">battery catalog</a> page.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <section class="panel" aria-labelledby="brands-title">
        <h2 id="brands-title">Brands (<?= count($brands) ?>)</h2>
        <form method="post" class="field-row">
            <?= csrfField() ?><?= formOnceField() ?>
            <input type="hidden" name="action" value="add_brand">
            <label>New brand<input name="name" maxlength="120" required></label>
            <div class="button-row"><button class="primary" type="submit">Add brand</button></div>
        </form>
        <ul class="work-list">
            <?php foreach ($brands as $brand): $inUse = $brand['bike_models'] + $brand['battery_models'] + $brand['shops'] > 0; ?>
                <li class="work-item catalog-item">
                    <form method="post" class="inline-form">
                        <?= csrfField() ?><?= formOnceField() ?>
                        <input type="hidden" name="action" value="rename_brand">
                        <input type="hidden" name="id" value="<?= (int) $brand['brand_id'] ?>">
                        <label><span class="visually-hidden">Name of brand <?= (int) $brand['brand_id'] ?></span><input name="name" maxlength="120" value="<?= h($brand['brand_name']) ?>" required></label>
                        <button class="secondary small" type="submit">Rename</button>
                    </form>
                    <span class="work-meta"><?= countOf($brand['bike_models'], 'bike model', 'bike models') ?> · <?= countOf($brand['battery_models'], 'battery', 'batteries') ?> · <?= countOf($brand['shops'], 'official shop', 'official shops') ?></span>
                    <?php if (!$inUse): ?>
                        <form method="post" class="inline-form">
                            <?= csrfField() ?><?= formOnceField() ?>
                            <input type="hidden" name="action" value="delete_brand">
                            <input type="hidden" name="id" value="<?= (int) $brand['brand_id'] ?>">
                            <button class="danger small" type="submit" data-confirm="Delete the brand <?= h($brand['brand_name']) ?>?">Delete</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p>A brand can be deleted only when no bike model, battery or official shop uses it.</p>
    </section>

    <section class="panel" aria-labelledby="bikes-title">
        <h2 id="bikes-title">Bike models (<?= count($bikeModels) ?>)</h2>
        <?php if (!$brands): ?>
            <p>Add a brand first.</p>
        <?php else: ?>
            <form method="post" class="field-row">
                <?= csrfField() ?><?= formOnceField() ?>
                <input type="hidden" name="action" value="add_bike">
                <label>Brand
                    <select name="brand_id" required>
                        <option value="">Choose</option>
                        <?php foreach ($brands as $brand): ?><option value="<?= (int) $brand['brand_id'] ?>"><?= h($brand['brand_name']) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>Model name<input name="name" maxlength="120" required></label>
                <div class="button-row"><button class="primary" type="submit">Add bike model</button></div>
            </form>
        <?php endif; ?>
        <?php if (!$bikeModels): ?>
            <p>No bike models yet.</p>
        <?php else: ?>
            <ul class="work-list">
                <?php foreach ($bikeModels as $model): ?>
                    <li class="work-item catalog-item">
                        <form method="post" class="inline-form">
                            <?= csrfField() ?><?= formOnceField() ?>
                            <input type="hidden" name="action" value="rename_bike">
                            <input type="hidden" name="id" value="<?= (int) $model['bike_model_id'] ?>">
                            <strong class="brand-tag"><?= h($model['brand_name']) ?></strong>
                            <label><span class="visually-hidden">Name of bike model <?= (int) $model['bike_model_id'] ?></span><input name="name" maxlength="120" value="<?= h($model['model_name']) ?>" required></label>
                            <button class="secondary small" type="submit">Rename</button>
                        </form>
                        <span class="work-meta"><?= countOf($model['bikes'], 'registered bike', 'registered bikes') ?> · fits <?= countOf($model['batteries'], 'battery', 'batteries') ?></span>
                        <?php if ((int) $model['bikes'] === 0): ?>
                            <form method="post" class="inline-form">
                                <?= csrfField() ?><?= formOnceField() ?>
                                <input type="hidden" name="action" value="delete_bike">
                                <input type="hidden" name="id" value="<?= (int) $model['bike_model_id'] ?>">
                                <button class="danger small" type="submit" data-confirm="Delete the bike model <?= h($model['model_name']) ?> and its fit list?">Delete</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>Deleting a bike model also removes its fit list. It is refused while any bike or request uses the model.</p>
        <?php endif; ?>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
