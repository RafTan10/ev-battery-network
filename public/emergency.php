<?php
require_once __DIR__ . '/../app/auth.php';
$customerId = requireLogin('customer');
require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/queries/emergency.php';
require_once __DIR__ . '/../app/queries/bikes.php';

const REQUEST_STATUS_LABELS = [
    'pending' => 'Waiting for a shop', 'accepted' => 'Accepted', 'dispatched' => 'Mechanic on the way',
    'out_for_delivery' => 'Battery on the way', 'delivered' => 'Delivered', 'completed' => 'Completed',
    'cancelled' => 'Cancelled',
];

function coordinate(string $field, float $limit): ?float
{
    $value = trim(postValue($field));
    if (!preg_match('/^-?[0-9]{1,3}(\.[0-9]{1,8})?$/D', $value) || abs((float) $value) > $limit) {
        return null;
    }
    return (float) $value;
}

$error = '';
$draft = ['request_type' => 'battery_delivery', 'battery_model_id' => '', 'bike_model_id' => '', 'latitude' => '', 'longitude' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/emergency.php');
    $action = postValue('action');
    try {
        if ($action === 'request') {
            foreach (array_keys($draft) as $field) $draft[$field] = postValue($field);
            $type = postValue('request_type');
            if (!in_array($type, ['battery_delivery', 'mechanic_visit'], true)) {
                throw new InvalidArgumentException('Choose a battery delivery or a mechanic visit.');
            }
            $lat = coordinate('latitude', 90);
            $lng = coordinate('longitude', 180);
            if ($lat === null || $lng === null) {
                throw new InvalidArgumentException('Share your location or drop a pin on the map first.');
            }
            $batteryId = positiveId(postValue('battery_model_id'));
            $bikeModelId = positiveId(postValue('bike_model_id'));
            if ($type === 'battery_delivery' && $batteryId === null) throw new InvalidArgumentException('Choose the battery you need.');
            if ($type === 'mechanic_visit' && $bikeModelId === null) throw new InvalidArgumentException('Choose your bike model.');
            [$requestId, $shops] = createEmergency($customerId, $type, $batteryId, $bikeModelId, $lat, $lng, dhakaNow());
            flash('success', "Request #$requestId sent to " . count($shops) . ' nearby shop' . (count($shops) === 1 ? '' : 's')
                . ': ' . implode(', ', array_column($shops, 'shop_name')) . '.');
        } elseif ($action === 'reroute' || $action === 'cancel') {
            $requestId = positiveId(postValue('request_id'));
            if ($requestId === null) throw new InvalidArgumentException('That request is not on your account.');
            if ($action === 'cancel') {
                cancelOwnEmergency($customerId, $requestId);
                flash('success', "Request #$requestId cancelled.");
            } else {
                $shops = rerouteEmergency($customerId, $requestId);
                flash('success', "Request #$requestId also sent to " . implode(', ', array_column($shops, 'shop_name')) . '.');
            }
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/emergency.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Emergency request failed with code ' . $exception->getCode());
        $error = 'The request could not be saved. Please try again.';
    }
}

try {
    $maps = is_file(__DIR__ . '/../config/local.php') ? projectConfig()['maps'] ?? [] : [];
    $myBikes = customerBikes($customerId);
    $fitting = batteriesForCustomerBikes($customerId);
    $fitIds = [];
    foreach ($fitting as $list) foreach ($list as $battery) $fitIds[$battery['battery_model_id']] = true;
    $batteries = db()->query("SELECT m.battery_model_id, m.model_number, m.voltage_v, m.capacity_ah, COALESCE(b.brand_name, 'Local') AS brand_name
                              FROM battery_model m LEFT JOIN brand b ON b.brand_id = m.brand_id
                              ORDER BY m.model_number")->fetch_all(MYSQLI_ASSOC);
    $bikeModels = bikeModelChoices();
    $requests = emergencyList('customer', $customerId);
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Emergency help could not be loaded. Please try again.');
}

$pageTitle = 'Emergency help';
$activePage = 'dashboard';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css', '/assets/css/orders.css', '/assets/css/emergency.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops emergency">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Emergency help</h1>
    <p class="muted">Stranded? Ask for a battery delivery or a mechanic. Your request goes to the nearest shops that can help, and the first to accept handles it.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <form method="post" class="panel" id="emergency-form">
        <?= csrfField() ?><?= formOnceField() ?>
        <input type="hidden" name="action" value="request">
        <h2>1. What do you need?</h2>
        <fieldset class="choice-row">
            <legend class="visually-hidden">Request type</legend>
            <label><input type="radio" name="request_type" value="battery_delivery" <?= $draft['request_type'] !== 'mechanic_visit' ? 'checked' : '' ?>> Battery delivery</label>
            <label><input type="radio" name="request_type" value="mechanic_visit" <?= $draft['request_type'] === 'mechanic_visit' ? 'checked' : '' ?>> Mechanic visit</label>
        </fieldset>
        <div class="field-row">
            <label data-for="battery_delivery">Battery
                <select name="battery_model_id">
                    <option value="">Choose a battery</option>
                    <?php foreach ([true, false] as $fits): ?>
                        <?php $group = array_filter($batteries, fn($b) => isset($fitIds[$b['battery_model_id']]) === $fits); ?>
                        <?php if ($group): ?>
                            <optgroup label="<?= $fits ? 'Fits your bikes' : 'Other batteries' ?>">
                                <?php foreach ($group as $b): ?>
                                    <option value="<?= (int) $b['battery_model_id'] ?>" <?= (string) $b['battery_model_id'] === $draft['battery_model_id'] ? 'selected' : '' ?>><?= h($b['model_number'] . ' · ' . $b['brand_name'] . ' · ' . (float) $b['voltage_v'] . ' V ' . (float) $b['capacity_ah'] . ' Ah') ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </label>
            <label data-for="mechanic_visit">Bike
                <select name="bike_model_id">
                    <option value="">Choose your bike</option>
                    <?php if ($myBikes): ?>
                        <optgroup label="Your bikes">
                            <?php foreach ($myBikes as $bike): ?>
                                <option value="<?= (int) $bike['bike_model_id'] ?>"><?= h($bike['plate_number'] . ' · ' . $bike['brand_name'] . ' ' . $bike['model_name']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <optgroup label="All bike models">
                        <?php foreach ($bikeModels as $model): ?>
                            <option value="<?= (int) $model['bike_model_id'] ?>" <?= (string) $model['bike_model_id'] === $draft['bike_model_id'] ? 'selected' : '' ?>><?= h($model['brand_name'] . ' · ' . $model['model_name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </label>
        </div>
        <?php if (!$myBikes): ?><p><a href="/bikes.php">Add your bike</a> to see which batteries fit it.</p><?php endif; ?>

        <h2>2. Where are you?</h2>
        <div class="button-row">
            <button type="button" class="secondary" id="use-location">Use my location</button>
            <span id="location-status" role="status" class="muted">Share your location or tap the map to drop a pin.</span>
        </div>
        <div id="pin-map" class="pin-map"
             data-key="<?= h(trim($maps['browser_key'] ?? '')) ?>"
             data-map-id="<?= h(trim($maps['map_id'] ?? '')) ?>"
             aria-label="Map for choosing your location"></div>
        <div class="field-row coordinates">
            <label>Latitude<input name="latitude" id="latitude" inputmode="decimal" value="<?= h($draft['latitude']) ?>" required></label>
            <label>Longitude<input name="longitude" id="longitude" inputmode="decimal" value="<?= h($draft['longitude']) ?>" required></label>
        </div>
        <p>Shops see this point and your phone number so they can reach you.</p>
        <div class="button-row"><button class="primary" type="submit">Send emergency request</button></div>
    </form>

    <section class="panel" aria-labelledby="requests-title">
        <h2 id="requests-title">My requests</h2>
        <?php if (!$requests): ?>
            <p>No emergency requests yet.</p>
        <?php else: ?>
            <ul class="work-list">
                <?php foreach ($requests as $r): $id = (int) $r['activity_id']; $status = $r['request_status']; ?>
                    <li class="work-item">
                        <div class="work-head">
                            <strong>Request #<?= $id ?></strong>
                            <span><?= $r['request_type'] === 'battery_delivery' ? 'Battery delivery · ' . h($r['battery']) : 'Mechanic visit · ' . h($r['bike']) ?></span>
                            <span class="status <?= $status === 'cancelled' ? 'off' : (in_array($status, ['delivered', 'completed'], true) ? 'done' : ($status === 'pending' ? 'none' : 'on')) ?>"><?= h(REQUEST_STATUS_LABELS[$status] ?? $status) ?></span>
                        </div>
                        <p class="work-meta">Sent <?= h(showTime($r['created_at'])) ?> · location <?= h((float) $r['latitude'] . ', ' . (float) $r['longitude']) ?></p>
                        <?php if ($r['handling_shop']): ?>
                            <p>Handled by <a href="/shop.php?id=<?= (int) $r['handling_shop_id'] ?>"><?= h($r['handling_shop']) ?></a><?= $r['order_id'] ? ' · <a href="/orders.php?id=' . (int) $r['order_id'] . '">battery sale #' . (int) $r['order_id'] . '</a>' : '' ?></p>
                        <?php elseif ($status === 'pending'): ?>
                            <p>Sent to: <?php foreach (routedShops($id) as $i => $s): ?><?= $i ? ', ' : '' ?><?= h($s['shop_name']) ?><?= $s['assignment_status'] === 'declined' ? ' (declined)' : '' ?><?php endforeach; ?></p>
                            <div class="button-row">
                                <?php if ((int) $r['declined'] === (int) $r['routed']): ?>
                                    <form method="post"><?= csrfField() ?><?= formOnceField() ?><input type="hidden" name="action" value="reroute"><input type="hidden" name="request_id" value="<?= $id ?>"><button class="primary small" type="submit">Send to more shops</button></form>
                                <?php endif; ?>
                                <form method="post"><?= csrfField() ?><?= formOnceField() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="request_id" value="<?= $id ?>"><button class="secondary small" type="submit" data-confirm="Cancel request #<?= $id ?>?">Cancel request</button></form>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<script src="/assets/js/emergency-map.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
