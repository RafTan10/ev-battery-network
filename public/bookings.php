<?php
require_once __DIR__ . '/../app/auth.php';
$customerId = requireLogin('customer');
require_once __DIR__ . '/../app/queries/bookings.php';
require_once __DIR__ . '/../app/queries/bikes.php';
require_once __DIR__ . '/../app/queries/profile.php';

const BOOKING_STATUS_LABELS = [
    'booked' => 'Booked', 'open' => 'In the workshop', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
];
const BOOKING_STATUS_CLASSES = ['booked' => 'none', 'open' => 'on', 'completed' => 'done', 'cancelled' => 'off'];
const DAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

// A datetime-local value (2027-01-05T14:30) read as Dhaka time, or null.
function appointmentValue(string $value): ?DateTimeImmutable
{
    $zone = new DateTimeZone('Asia/Dhaka');
    $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($value), $zone);
    if (!$time || $time->format('Y-m-d\TH:i') !== trim($value)) {
        return null;
    }
    return $time;
}

$error = '';
$draft = ['shop_id' => (string) ($_GET['shop'] ?? ''), 'bike_id' => '', 'appointment_at' => '', 'problem_description' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/bookings.php');
    $action = postValue('action');
    try {
        if ($action === 'book') {
            foreach (array_keys($draft) as $field) $draft[$field] = postValue($field);
            $shopId = positiveId(postValue('shop_id'));
            if ($shopId === null) throw new InvalidArgumentException('Choose a shop from the list.');
            $bikeId = positiveId(postValue('bike_id'));
            if ($bikeId === null) throw new InvalidArgumentException('Choose one of your bikes.');
            $at = appointmentValue(postValue('appointment_at'));
            if ($at === null) throw new InvalidArgumentException('Choose an appointment date and time.');
            $problem = trim(str_replace("\r\n", "\n", postValue('problem_description')));
            if ($problem === '') throw new InvalidArgumentException('Describe what needs servicing or repair.');
            if (mb_strlen($problem, 'UTF-8') > 2000) throw new InvalidArgumentException('Keep the description under 2000 characters.');
            $bookingId = createBooking($customerId, $shopId, $bikeId, $at, $problem, dhakaNow());
            flash('success', "Booking #$bookingId confirmed for " . $at->format('l, j M Y, H:i') . '.');
        } elseif ($action === 'cancel') {
            $bookingId = positiveId(postValue('booking_id'));
            if ($bookingId === null) throw new InvalidArgumentException('That booking is not on your account.');
            cancelOwnBooking($customerId, $bookingId, dhakaNow());
            flash('success', "Booking #$bookingId cancelled.");
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/bookings.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Booking failed with code ' . $exception->getCode());
        $error = 'The booking could not be saved. Please try again.';
    }
}

try {
    $now = dhakaNow();
    $shops = bookableShops();
    $bikes = customerBikes($customerId);
    $bookings = customerBookings($customerId);
    $hours = [];
    foreach ($shops as $shop) $hours[$shop['shop_id']] = openingHours((int) $shop['shop_id']);
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Bookings could not be loaded. Please try again.');
}
$minTime = $now->modify('+1 hour')->format('Y-m-d\TH:00');
$maxTime = $now->modify('+' . BOOKING_DAYS_AHEAD . ' days')->format('Y-m-d\T23:59');

$pageTitle = 'Service bookings';
$activePage = 'dashboard';
$pageStyles = ['/assets/css/operator.css', '/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Service bookings</h1>
    <p class="muted">Book servicing or repair for one of your bikes. Official shops only service their own brand.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <section class="panel" aria-labelledby="book-title">
        <h2 id="book-title">Book an appointment</h2>
        <?php if (!$bikes): ?>
            <p>Add your bike under <a href="/bikes.php">My bikes</a> first, then come back to book.</p>
        <?php elseif (!$shops): ?>
            <p>No shop is taking servicing and repair bookings right now.</p>
        <?php else: ?>
            <form method="post" class="field-row">
                <?= csrfField() ?><?= formOnceField() ?>
                <input type="hidden" name="action" value="book">
                <label>Shop
                    <select name="shop_id" required>
                        <option value="">Select a shop</option>
                        <?php foreach ($shops as $shop): ?>
                            <option value="<?= (int) $shop['shop_id'] ?>" <?= (string) $shop['shop_id'] === $draft['shop_id'] ? 'selected' : '' ?>><?= h($shop['shop_name'] . ' · ' . $shop['area'] . ' · ' . ($shop['shop_type'] === 'Official' ? $shop['brand_name'] . ' only' : 'All brands')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Bike
                    <select name="bike_id" required>
                        <option value="">Select a bike</option>
                        <?php foreach ($bikes as $bike): ?>
                            <option value="<?= (int) $bike['bike_id'] ?>" <?= (string) $bike['bike_id'] === $draft['bike_id'] ? 'selected' : '' ?>><?= h($bike['plate_number'] . ' · ' . $bike['brand_name'] . ' ' . $bike['model_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Date and time
                    <input type="datetime-local" name="appointment_at" min="<?= h($minTime) ?>" max="<?= h($maxTime) ?>" step="900" value="<?= h($draft['appointment_at']) ?>" required>
                </label>
                <label class="wide">What needs doing?<textarea name="problem_description" maxlength="2000" required><?= h($draft['problem_description']) ?></textarea></label>
                <div class="button-row"><button class="primary" type="submit">Book appointment</button></div>
            </form>
            <p class="muted">Times are Dhaka time, within the shop's opening hours, up to <?= BOOKING_DAYS_AHEAD ?> days ahead. The shop records the final cost when the work is done.</p>
            <details>
                <summary>Opening hours and service rates</summary>
                <div class="table-scroll">
                    <table class="data-table stacked">
                        <thead><tr><th scope="col">Shop</th><th scope="col">Services</th><th scope="col">Opening hours</th><th scope="col" class="num">Rate from</th></tr></thead>
                        <tbody>
                            <?php foreach ($shops as $shop): ?>
                                <tr>
                                    <th scope="row" data-label="Shop"><a href="/shop.php?id=<?= (int) $shop['shop_id'] ?>"><?= h($shop['shop_name']) ?></a><br><small><?= h($shop['area']) ?></small></th>
                                    <td data-label="Services"><?= h($shop['shop_type'] === 'Official' ? $shop['brand_name'] . ' bikes only' : 'All brands') ?></td>
                                    <td data-label="Opening hours"><span><?php $open = []; foreach ($hours[$shop['shop_id']] as $day => $text) $open[] = DAY_NAMES[$day] . ' ' . ($text === '' ? 'closed' : $text); ?><?= h(implode(' · ', $open)) ?></span></td>
                                    <td class="num" data-label="Rate from"><?= $shop['service_rate'] === null ? '—' : h(bdt($shop['service_rate'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="mine-title">
        <h2 id="mine-title">My bookings</h2>
        <?php if (!$bookings): ?>
            <p>No bookings yet.</p>
        <?php else: ?>
            <ul class="work-list">
                <?php foreach ($bookings as $b): $id = (int) $b['activity_id']; ?>
                    <li class="work-item">
                        <div class="work-head">
                            <strong>Booking #<?= $id ?></strong>
                            <span><?= h($b['shop_name']) ?></span>
                            <span class="status <?= BOOKING_STATUS_CLASSES[$b['job_status']] ?>"><?= h(BOOKING_STATUS_LABELS[$b['job_status']]) ?></span>
                        </div>
                        <p class="work-meta"><?= h($b['plate_number'] . ' · ' . $b['brand_name'] . ' ' . $b['model_name']) ?> · Appointment <?= h(showTime($b['appointment_at'])) ?></p>
                        <p><?= nl2br(h($b['problem_description'])) ?></p>
                        <?php if ($b['job_status'] === 'completed'): ?>
                            <p><strong>Cost:</strong> <?= h(bdt($b['cost'])) ?><?= $b['work_notes'] ? ' · ' . h($b['work_notes']) : '' ?></p>
                        <?php endif; ?>
                        <?php if ($b['job_status'] === 'booked' && $b['appointment_at'] > sqlTime($now)): ?>
                            <form method="post" class="button-row">
                                <?= csrfField() ?><?= formOnceField() ?>
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="booking_id" value="<?= $id ?>">
                                <button class="secondary" type="submit" data-confirm="Cancel this booking?">Cancel booking</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
