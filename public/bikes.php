<?php
require_once __DIR__ . '/../app/auth.php';
$customerId = requireLogin('customer');
require_once __DIR__ . '/../app/operator-tools.php';
require_once __DIR__ . '/../app/queries/bikes.php';

$error = '';
$draft = ['plate_number' => '', 'bike_model_id' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/bikes.php');
    try {
        $action = postValue('action');
        if ($action === 'add') {
            $draft = ['plate_number' => postValue('plate_number'), 'bike_model_id' => postValue('bike_model_id')];
            $plate = normalizePlate(postValue('plate_number'));
            if ($plate === null) throw new InvalidArgumentException('Enter a plate number of up to 40 characters.');
            $modelId = positiveId(postValue('bike_model_id'));
            if ($modelId === null) throw new InvalidArgumentException('Choose a bike model from the list.');
            $result = addCustomerBike($customerId, $modelId, $plate);
            flash('success', $result === 'claimed' ? "$plate was already in a shop's records and is now linked to your account." : "$plate added.");
        } elseif ($action === 'remove') {
            $bikeId = positiveId(postValue('bike_id'));
            if ($bikeId === null) throw new InvalidArgumentException('That bike is not on your list.');
            [$plate, $how] = removeCustomerBike($customerId, $bikeId);
            flash('success', $how === 'released' ? "$plate removed from your list. Shops keep their service records for it." : "$plate removed.");
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/bikes.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Bike change failed with code ' . $exception->getCode());
        $error = 'The bike could not be saved. Please try again.';
    }
}

try {
    $bikes = customerBikes($customerId);
    $fitting = batteriesForCustomerBikes($customerId);
    $models = bikeModelChoices();
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Your bikes could not be loaded. Please try again.');
}

$pageTitle = 'My bikes';
$activePage = 'dashboard';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>My bikes</h1>
    <p class="muted">Add your bike to see which batteries fit it and where they are in stock.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <section class="panel" aria-labelledby="add-title">
        <h2 id="add-title">Add a bike</h2>
        <?php if (!$models): ?>
            <p>No bike models are in the catalog yet. Please check back later.</p>
        <?php else: ?>
            <form method="post" class="field-row">
                <?= csrfField() ?><?= formOnceField() ?>
                <input type="hidden" name="action" value="add">
                <label>Brand and model
                    <select name="bike_model_id" required>
                        <option value="">Choose</option>
                        <?php foreach ($models as $model): ?>
                            <option value="<?= (int) $model['bike_model_id'] ?>" <?= (string) $model['bike_model_id'] === $draft['bike_model_id'] ? 'selected' : '' ?>><?= h($model['brand_name'] . ' · ' . $model['model_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Plate number<input name="plate_number" maxlength="40" placeholder="DHAKA METRO HA 12-3456" value="<?= h($draft['plate_number']) ?>" required></label>
                <div class="button-row"><button class="primary" type="submit">Add bike</button></div>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="list-title">
        <h2 id="list-title">Your bikes (<?= count($bikes) ?>)</h2>
        <?php if (!$bikes): ?>
            <p>You have not added a bike yet.</p>
        <?php else: ?>
            <ul class="work-list">
                <?php foreach ($bikes as $bike): $id = (int) $bike['bike_id']; $list = $fitting[$id] ?? []; ?>
                    <li class="work-item">
                        <div class="work-head"><strong><?= h($bike['plate_number']) ?></strong><span><?= h($bike['brand_name'] . ' · ' . $bike['model_name']) ?></span></div>
                        <?php if (!$list): ?>
                            <p class="work-meta">No batteries are listed for this model yet.</p>
                        <?php else: ?>
                            <p class="work-meta">Fitting batteries:
                                <?php foreach ($list as $i => $battery): ?><?= $i ? ', ' : '' ?><?= h($battery['model_number']) ?> (<?= h($battery['brand_name']) ?>, <?= (float) $battery['voltage_v'] ?> V <?= (float) $battery['capacity_ah'] ?> Ah)<?php endforeach; ?>
                            </p>
                            <p><a href="/batteries.php?bike_id=<?= $id ?>">See these batteries and where they are in stock</a></p>
                        <?php endif; ?>
                        <form method="post" class="button-row">
                            <?= csrfField() ?><?= formOnceField() ?>
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="bike_id" value="<?= $id ?>">
                            <button class="secondary small" type="submit" data-confirm="Remove <?= h($bike['plate_number']) ?> from your list?">Remove from my list</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>Removing a bike that a shop has serviced keeps the shop's records. It only unlinks the bike from your account.</p>
        <?php endif; ?>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
