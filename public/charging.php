<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/charging.php';

// A blank end time means now. Otherwise read the datetime-local value as Dhaka time.
function endTime(string $value, DateTimeImmutable $now): DateTimeImmutable
{
    if (trim($value) === '') {
        return $now;
    }
    $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($value), new DateTimeZone('Asia/Dhaka'));
    if (!$time || $time->format('Y-m-d\TH:i') !== trim($value)) {
        throw new InvalidArgumentException('Enter a valid end time or leave it blank for now.');
    }
    return $time;
}

$error = '';
$plateInput = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/charging.php');
    $now = dhakaNow();
    try {
        $action = postValue('action');
        if ($action === 'start') {
            $plateInput = postValue('plate_number');
            $plate = normalizePlate($plateInput);
            if ($plate === null) {
                throw new InvalidArgumentException('Enter a plate number of up to 40 characters.');
            }
            startCharging($operatorId, $plate, $now);
            flash('success', "Charging started for $plate.");
        } elseif ($action === 'finish') {
            $activityId = positiveId(postValue('activity_id'));
            if ($activityId === null) {
                throw new InvalidArgumentException('That charging session does not belong to your shop.');
            }
            $done = finishCharging($operatorId, $activityId, endTime(postValue('ended_at'), $now), $now);
            flash('success', 'Finished ' . $done['plate_number'] . ': ' . showDuration((int) $done['seconds'])
                . ' at ' . bdt($done['hourly_rate_applied']) . ' per hour. Total ' . bdt($done['total_cost']) . '.');
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/charging.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Charging change failed with code ' . $exception->getCode());
        $error = 'The charging session could not be saved. Please try again.';
    }
}

try {
    $now = dhakaNow();
    $shop = operatorShop($operatorId);
    $verified = $shop['verification_status'] === 'verified';
    $shopId = (int) $shop['shop_id'];
    $active = $verified ? activeCharging($shopId, $now) : [];
    $recent = $verified ? recentCharging($shopId) : [];
    $offer = null;
    foreach ($verified ? serviceCatalogForShop($shopId) : [] as $service) {
        if ((int) $service['service_type_id'] === SERVICE_CHARGING && $service['is_available'] !== null) $offer = $service;
    }
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Charging sessions could not be loaded. Please try again.');
}
$canStart = $offer && $offer['is_available'] && $offer['service_rate'] !== null;

$pageTitle = 'Walk-in charging';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Walk-in charging</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · Times are Dhaka time. Payment is recorded separately.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$verified): ?>
        <?= pendingShopPanel() ?>
    <?php else: ?>
        <section class="panel" aria-labelledby="start-title">
            <h2 id="start-title">Start a session</h2>
            <?php if ($canStart): ?>
                <p>Current rate <?= h(bdt($offer['service_rate'])) ?> per hour. The session keeps this rate even if you change it later.</p>
                <form method="post" class="field-row">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="start">
                    <label>Plate number<input name="plate_number" maxlength="40" placeholder="DHAKA METRO HA 12-3456" value="<?= h($plateInput) ?>" required></label>
                    <div class="button-row"><button class="primary" type="submit">Start charging</button></div>
                </form>
            <?php else: ?>
                <p>Charging is <?= $offer ? 'temporarily unavailable' : 'not offered' ?> at your shop. <a href="/services.php">Turn it on under Services</a> to start new sessions. Active sessions can still be finished.</p>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="active-title">
            <h2 id="active-title">Charging now (<?= count($active) ?>)</h2>
            <?php if (!$active): ?>
                <p>No bikes are charging.</p>
            <?php else: ?>
                <ul class="work-list">
                    <?php foreach ($active as $session): ?>
                        <li class="work-item">
                            <div class="work-head">
                                <strong><?= h($session['plate_number']) ?></strong>
                                <span class="status on">Charging</span>
                            </div>
                            <p class="work-meta">Started <?= h(showTime($session['started_at'])) ?> · <?= showDuration((int) $session['seconds']) ?> so far · <?= h(bdt($session['hourly_rate_applied'])) ?> per hour</p>
                            <form method="post" class="field-row">
                                <?= csrfField() ?><?= formOnceField() ?>
                                <input type="hidden" name="action" value="finish">
                                <input type="hidden" name="activity_id" value="<?= (int) $session['activity_id'] ?>">
                                <label>End time (blank = now)<input type="datetime-local" name="ended_at" min="<?= h(date('Y-m-d\TH:i', strtotime($session['started_at']))) ?>" max="<?= $now->format('Y-m-d\TH:i') ?>"></label>
                                <div class="button-row"><button class="secondary" type="submit">Finish session</button></div>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="recent-title">
            <h2 id="recent-title">Recently completed</h2>
            <?php if (!$recent): ?>
                <p>No completed sessions yet.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table stacked">
                        <thead><tr><th scope="col">Plate</th><th scope="col">Started</th><th scope="col">Ended</th><th scope="col">Duration</th>
                            <th scope="col" class="num">Rate / hour</th><th scope="col" class="num">Total</th></tr></thead>
                        <tbody>
                            <?php foreach ($recent as $session): ?>
                                <tr>
                                    <th scope="row" data-label="Plate"><?= h($session['plate_number']) ?></th>
                                    <td data-label="Started"><?= h(showTime($session['started_at'])) ?></td>
                                    <td data-label="Ended"><?= h(showTime($session['ended_at'])) ?></td>
                                    <td data-label="Duration"><?= showDuration((int) $session['seconds']) ?></td>
                                    <td class="num" data-label="Rate / hour"><?= h(bdt($session['hourly_rate_applied'])) ?></td>
                                    <td class="num" data-label="Total"><strong><?= h(bdt($session['total_cost'])) ?></strong></td>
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
