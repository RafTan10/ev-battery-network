<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/jobs.php';
require_once __DIR__ . '/../app/queries/bookings.php';

function jobText(string $field, int $limit, bool $required, string $label): ?string
{
    $value = trim(str_replace("\r\n", "\n", postValue($field)));
    if ($value === '') {
        if ($required) throw new InvalidArgumentException("Describe the $label.");
        return null;
    }
    if (mb_strlen($value, 'UTF-8') > $limit) {
        throw new InvalidArgumentException("Keep the $label under $limit characters.");
    }
    return $value;
}

function jobCost(): ?string
{
    if (trim(postValue('cost')) === '') return null;
    $cost = moneyValue(postValue('cost'));
    if ($cost === null) {
        throw new InvalidArgumentException('Enter a cost from 0.00 to 9999999999.99 with at most two decimals.');
    }
    return $cost;
}

$error = '';
$draft = ['plate_number' => '', 'bike_model_id' => '', 'problem_description' => '', 'work_notes' => '', 'cost' => null];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/jobs.php');
    $action = postValue('action');
    try {
        if ($action === 'open') {
            $draft = ['plate_number' => postValue('plate_number'), 'bike_model_id' => postValue('bike_model_id'),
                      'problem_description' => postValue('problem_description'),
                      'work_notes' => postValue('work_notes'), 'cost' => postValue('cost')];
            $plate = normalizePlate(postValue('plate_number'));
            if ($plate === null) {
                throw new InvalidArgumentException('Enter a plate number of up to 40 characters.');
            }
            $modelId = positiveId(postValue('bike_model_id'));
            if ($modelId === null) {
                throw new InvalidArgumentException('Choose a bike model from the list.');
            }
            $problem = jobText('problem_description', 2000, true, 'problem');
            openRepair($operatorId, $plate, $modelId, $problem, jobText('work_notes', 4000, false, 'work notes'),
                       jobCost(), dhakaNow());
            flash('success', "Repair job opened for $plate.");
        } elseif ($action === 'save' || $action === 'complete') {
            $jobId = positiveId(postValue('activity_id'));
            if ($jobId === null) {
                throw new InvalidArgumentException('That job does not belong to your shop.');
            }
            updateRepair($operatorId, $jobId, jobText('work_notes', 4000, false, 'work notes'), jobCost(), $action === 'complete');
            flash('success', $action === 'complete' ? "Job #$jobId completed." : "Job #$jobId saved.");
        } elseif ($action === 'start_booking' || $action === 'cancel_booking') {
            $jobId = positiveId(postValue('activity_id'));
            if ($jobId === null) {
                throw new InvalidArgumentException('That booking does not belong to your shop.');
            }
            $start = $action === 'start_booking';
            $plate = shopBookingAction($operatorId, $jobId, $start ? 'start' : 'cancel');
            flash('success', $start ? "Booking #$jobId for $plate started. It is now an open job." : "Booking #$jobId for $plate cancelled.");
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/jobs.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Service job change failed with code ' . $exception->getCode());
        $error = 'The job could not be saved. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $shopId = (int) $shop['shop_id'];
    $models = $verified ? serviceableBikeModels($shopId) : [];
    $current = $verified ? shopJobs($shopId, false) : [];
    $finished = $verified ? shopJobs($shopId, true) : [];
    $offer = null;
    foreach ($verified ? serviceCatalogForShop($shopId) : [] as $service) {
        if ((int) $service['service_type_id'] === SERVICE_REPAIR && $service['is_available'] !== null) $offer = $service;
    }
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Service jobs could not be loaded. Please try again.');
}
$canOpen = $offer && $offer['is_available'];
// The shop rate is only a starting value. The operator records the final cost.
$draft['cost'] ??= $canOpen ? ($offer['service_rate'] ?? '') : '';

$pageTitle = 'Service jobs';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Servicing and repair jobs</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · <?= ($shop['shop_type'] ?? '') === 'Official' ? 'Official shop: your brand\'s bikes only.' : 'Walk-in repairs for any brand.' ?></p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php else: ?>
        <section class="panel" aria-labelledby="open-title">
            <h2 id="open-title">Open a walk-in repair</h2>
            <?php if (!$canOpen): ?>
                <p>Servicing and repair is <?= $offer ? 'temporarily unavailable' : 'not offered' ?> at your shop. <a href="/services.php">Turn it on under Services</a> to open new jobs. Open jobs can still be completed.</p>
            <?php elseif (!$models): ?>
                <p>No eligible bike models are in the catalog yet. For local testing, run <code>php scripts/dev-bike-models.php --apply</code>.</p>
            <?php else: ?>
                <p>An existing plate reuses its bike record. New plates are recorded without an owner.</p>
                <form method="post" class="field-row">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="open">
                    <label>Plate number<input name="plate_number" maxlength="40" value="<?= h($draft['plate_number']) ?>" required></label>
                    <label>Bike model
                        <select name="bike_model_id" required>
                            <option value="">Select a model</option>
                            <?php foreach ($models as $model): ?>
                                <option value="<?= (int) $model['bike_model_id'] ?>" <?= (string) $model['bike_model_id'] === $draft['bike_model_id'] ? 'selected' : '' ?>><?= h($model['brand_name'] . ' · ' . $model['model_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Estimated cost (optional)<input name="cost" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="<?= h($draft['cost']) ?>"></label>
                    <label class="wide">Problem<textarea name="problem_description" maxlength="2000" required><?= h($draft['problem_description']) ?></textarea></label>
                    <label class="wide">Work notes (optional)<textarea name="work_notes" maxlength="4000"><?= h($draft['work_notes']) ?></textarea></label>
                    <div class="button-row"><button class="primary" type="submit">Open job</button></div>
                </form>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="current-title">
            <h2 id="current-title">Current jobs (<?= count($current) ?>)</h2>
            <?php if (!$current): ?>
                <p>No open or booked jobs.</p>
            <?php else: ?>
                <ul class="work-list">
                    <?php foreach ($current as $job): $jobId = (int) $job['activity_id']; ?>
                        <li class="work-item">
                            <div class="work-head">
                                <strong><?= h($job['plate_number']) ?></strong>
                                <span><?= h($job['brand_name'] . ' · ' . $job['model_name']) ?></span>
                                <span class="status <?= $job['job_status'] === 'open' ? 'on' : 'none' ?>"><?= h(ucfirst($job['job_status'])) ?></span>
                            </div>
                            <p class="work-meta">Job #<?= $jobId ?> · <?= $job['job_status'] === 'booked' ? 'Booked' : 'Opened' ?> <?= h(showTime($job['created_at'])) ?><?= $job['appointment_at'] ? ' · Appointment ' . h(showTime($job['appointment_at'])) : '' ?></p>
                            <p><strong>Problem:</strong> <?= nl2br(h($job['problem_description'])) ?></p>
                            <?php if ($job['job_status'] === 'open'): ?>
                                <form method="post" class="field-row">
                                    <?= csrfField() ?><?= formOnceField() ?>
                                    <input type="hidden" name="activity_id" value="<?= $jobId ?>">
                                    <label class="wide">Work notes<textarea name="work_notes" maxlength="4000"><?= h($job['work_notes']) ?></textarea></label>
                                    <label>Cost<input name="cost" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="<?= h($job['cost']) ?>" placeholder="0.00"></label>
                                    <div class="button-row">
                                        <button class="secondary" type="submit" name="action" value="save">Save</button>
                                        <button class="primary" type="submit" name="action" value="complete">Complete job</button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <p>Booked by customer <?= h($job['customer_phone'] ?? '') ?>. Start the job when the bike arrives.</p>
                                <form method="post" class="button-row">
                                    <?= csrfField() ?><?= formOnceField() ?>
                                    <input type="hidden" name="activity_id" value="<?= $jobId ?>">
                                    <button class="primary" type="submit" name="action" value="start_booking">Start job</button>
                                    <button class="secondary" type="submit" name="action" value="cancel_booking" data-confirm="Cancel this customer's booking?">Cancel booking</button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="done-title">
            <h2 id="done-title">Completed and cancelled</h2>
            <?php if (!$finished): ?>
                <p>No finished jobs yet.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table stacked">
                        <thead><tr><th scope="col">Job</th><th scope="col">Plate</th><th scope="col">Bike</th><th scope="col">Problem and notes</th>
                            <th scope="col">Status</th><th scope="col" class="num">Cost</th></tr></thead>
                        <tbody>
                            <?php foreach ($finished as $job): ?>
                                <tr>
                                    <td data-label="Job">#<?= (int) $job['activity_id'] ?></td>
                                    <th scope="row" data-label="Plate"><?= h($job['plate_number']) ?></th>
                                    <td data-label="Bike"><?= h($job['brand_name'] . ' · ' . $job['model_name']) ?></td>
                                    <td data-label="Problem"><span><?= h($job['problem_description']) ?><?= $job['work_notes'] ? '<br><small>' . h($job['work_notes']) . '</small>' : '' ?></span></td>
                                    <td data-label="Status"><span class="status <?= $job['job_status'] === 'completed' ? 'done' : 'off' ?>"><?= h(ucfirst($job['job_status'])) ?></span></td>
                                    <td class="num" data-label="Cost"><?= $job['cost'] === null ? '—' : h(bdt($job['cost'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
