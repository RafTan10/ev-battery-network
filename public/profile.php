<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/profile.php';
require_once __DIR__ . '/../app/profile.php';

$days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$error = '';
try {
    $shop = operatorShop($operatorId);
    $hours = openingHours($shop['shop_id']);
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Your shop could not be loaded. Please try again.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    try {
        foreach (['shop_name', 'area', 'street_address', 'latitude', 'longitude'] as $field) {
            $shop[$field] = trim(postValue($field));
        }
        foreach ($days as $day => $name) {
            if (!is_string($_POST['hours'][$day] ?? null)) {
                throw new InvalidArgumentException('Submit all seven days of the week.');
            }
            $hours[$day] = trim($_POST['hours'][$day]);
        }
        validateProfile($shop);
        saveProfile($operatorId, $shop, parseHours($hours, $days));
        $_SESSION['profile_saved'] = true;
        redirectTo('/profile.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        $error = 'Your changes could not be saved. Please try again.';
    }
}
$maps = projectConfig()['maps'] ?? [];
$pageTitle = 'Shop profile';
$activePage = 'operator';
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Shop profile</h1>
    <p class="muted"><?= h($shop['shop_type'] ?? 'Type pending') ?> · <?= h(ucfirst($shop['verification_status'])) ?> · Shop type is assigned by an admin.</p>
    <?php if (!empty($_SESSION['profile_saved'])): unset($_SESSION['profile_saved']); ?>
        <p class="success" role="status">Shop profile saved.</p>
    <?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <form method="post">
        <?= csrfField() ?>
        <div class="profile-grid">
            <section class="panel">
                <h2>Shop information</h2>
                <div class="stack">
                    <label>Shop name<input name="shop_name" maxlength="160" value="<?= h($shop['shop_name']) ?>" required></label>
                    <label>Area<input name="area" maxlength="100" value="<?= h($shop['area']) ?>" required></label>
                    <label>Street address<input name="street_address" maxlength="255" value="<?= h($shop['street_address']) ?>" required></label>
                    <div class="pair">
                        <label>Latitude<input name="latitude" type="number" step="any" min="-90" max="90" value="<?= h($shop['latitude']) ?>" required></label>
                        <label>Longitude<input name="longitude" type="number" step="any" min="-180" max="180" value="<?= h($shop['longitude']) ?>" required></label>
                    </div>
                    <small id="pin-message" role="status">Enter coordinates manually while Google Maps is unavailable.</small>
                    <div id="pin-map" hidden data-key="<?= h(trim($maps['browser_key'] ?? '')) ?>" data-map-id="<?= h(trim($maps['map_id'] ?? '')) ?>"></div>
                </div>
            </section>
            <section class="panel">
                <h2>Weekly opening hours</h2>
                <p>Use 24-hour Dhaka time. Leave closed days blank.</p>
                <div class="week">
                    <?php foreach ($days as $day => $name): ?>
                        <label><?= $name ?><input type="text" name="hours[<?= $day ?>]" placeholder="Closed" value="<?= h($hours[$day]) ?>"></label>
                    <?php endforeach; ?>
                </div>
                <p>Separate shifts with commas, for example 09:00-13:00, 14:00-19:00. Split overnight shifts at midnight.</p>
            </section>
        </div>
        <div class="save-row"><button class="primary" type="submit">Save changes</button><a href="/dashboard.php">Cancel</a></div>
    </form>
</main>
<script src="/assets/js/profile.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
