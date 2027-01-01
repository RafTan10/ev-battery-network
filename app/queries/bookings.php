<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/../operator-tools.php';

// #10 A customer books a servicing and repair appointment for one of their
// own bikes. A booking is an activity (customer + shop) plus a service_job
// with status 'booked' and an appointment time. The shop starts it, which
// turns it into an ordinary open #19 job, or either side cancels it first.

const BOOKING_DAYS_AHEAD = 60;

// Verified shops that offer servicing and repair right now.
function bookableShops(): array
{
    $service = SERVICE_REPAIR;
    $stmt = db()->prepare("SELECT s.shop_id, s.shop_name, s.area, s.shop_type, b.brand_name, o.service_rate
                           FROM shop s
                           JOIN offers o ON o.shop_id = s.shop_id AND o.service_type_id = ? AND o.is_available = 1
                           LEFT JOIN brand b ON b.brand_id = s.represented_brand_id
                           WHERE s.verification_status = 'verified'
                           ORDER BY s.area, s.shop_name");
    $stmt->bind_param('i', $service);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Is $at inside one of the shop's opening intervals on that weekday?
function withinOpeningHours(mysqli $db, int $shopId, DateTimeImmutable $at): bool
{
    $day = (int) $at->format('N');
    $time = $at->format('H:i:s');
    $stmt = $db->prepare('SELECT 1 FROM shop_opening_hours
                          WHERE shop_id = ? AND day_of_week = ? AND opens_at <= ? AND closes_at > ?');
    $stmt->bind_param('iiss', $shopId, $day, $time, $time);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_row();
}

function createBooking(int $customerId, int $shopId, int $bikeId, DateTimeImmutable $at,
                       string $problem, DateTimeImmutable $now): int
{
    if ($at <= $now) {
        throw new InvalidArgumentException('Choose an appointment time in the future.');
    }
    if ($at > $now->modify('+' . BOOKING_DAYS_AHEAD . ' days')) {
        throw new InvalidArgumentException('Appointments can be booked up to ' . BOOKING_DAYS_AHEAD . ' days ahead.');
    }

    $db = db();
    $db->begin_transaction();
    try {
        $shopQuery = $db->prepare("SELECT s.shop_id, s.shop_name, s.shop_type, s.represented_brand_id, o.is_available
                                   FROM shop s
                                   LEFT JOIN offers o ON o.shop_id = s.shop_id AND o.service_type_id = ?
                                   WHERE s.shop_id = ? AND s.verification_status = 'verified'
                                   FOR UPDATE");
        $service = SERVICE_REPAIR;
        $shopQuery->bind_param('ii', $service, $shopId);
        $shopQuery->execute();
        $shop = $shopQuery->get_result()->fetch_assoc();
        if (!$shop) {
            throw new InvalidArgumentException('Choose a shop from the list.');
        }
        if (!$shop['is_available']) {
            throw new InvalidArgumentException($shop['shop_name'] . ' is not taking servicing and repair bookings right now.');
        }

        $bikeQuery = $db->prepare('SELECT k.plate_number, m.brand_id, m.model_name, b.brand_name
                                   FROM bike k
                                   JOIN bike_model m ON m.bike_model_id = k.bike_model_id
                                   JOIN brand b ON b.brand_id = m.brand_id
                                   WHERE k.bike_id = ? AND k.owner_customer_id = ? FOR UPDATE');
        $bikeQuery->bind_param('ii', $bikeId, $customerId);
        $bikeQuery->execute();
        $bike = $bikeQuery->get_result()->fetch_assoc();
        if (!$bike) {
            throw new InvalidArgumentException('Choose one of your bikes. Add it under My bikes first.');
        }
        if ($shop['shop_type'] === 'Official' && (int) $bike['brand_id'] !== (int) $shop['represented_brand_id']) {
            throw new InvalidArgumentException($shop['shop_name'] . ' is an official shop and only services its own brand. '
                . 'Your ' . $bike['brand_name'] . ' ' . $bike['model_name'] . ' needs a ' . $bike['brand_name'] . ' or local shop.');
        }
        if (!withinOpeningHours($db, $shopId, $at)) {
            throw new InvalidArgumentException($shop['shop_name'] . ' is closed at ' . $at->format('l, j M Y, H:i')
                . '. Choose a time within its opening hours.');
        }

        $dupe = $db->prepare("SELECT j.activity_id FROM service_job j
                              JOIN activity a ON a.activity_id = j.activity_id
                              WHERE j.bike_id = ? AND a.handling_shop_id = ? AND j.job_status = 'booked' FOR UPDATE");
        $dupe->bind_param('ii', $bikeId, $shopId);
        $dupe->execute();
        if ($dupe->get_result()->fetch_row()) {
            throw new InvalidArgumentException($bike['plate_number'] . ' already has a booking at this shop. Cancel it to book a new time.');
        }

        $createdAt = sqlTime($now);
        $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, ?, ?)');
        $activity->bind_param('sii', $createdAt, $customerId, $shopId);
        $activity->execute();
        $activityId = $db->insert_id;

        $appointment = sqlTime($at);
        $job = $db->prepare("INSERT INTO service_job (activity_id, bike_id, service_type_id, appointment_at,
                                 problem_description, work_notes, job_status, cost)
                             VALUES (?, ?, ?, ?, ?, NULL, 'booked', NULL)");
        $job->bind_param('iiiss', $activityId, $bikeId, $service, $appointment, $problem);
        $job->execute();
        $db->commit();
        return $activityId;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// The customer may cancel their own booking until the appointment time.
function cancelOwnBooking(int $customerId, int $bookingId, DateTimeImmutable $now): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $find = $db->prepare('SELECT j.job_status, j.appointment_at FROM service_job j
                              JOIN activity a ON a.activity_id = j.activity_id
                              WHERE j.activity_id = ? AND a.customer_id = ? FOR UPDATE');
        $find->bind_param('ii', $bookingId, $customerId);
        $find->execute();
        $job = $find->get_result()->fetch_assoc();
        if (!$job) {
            throw new InvalidArgumentException('That booking is not on your account.');
        }
        if ($job['job_status'] !== 'booked') {
            throw new InvalidArgumentException($job['job_status'] === 'cancelled'
                ? 'This booking is already cancelled.'
                : 'The shop has already started this job, so it can no longer be cancelled here. Contact the shop.');
        }
        if ($job['appointment_at'] <= sqlTime($now)) {
            throw new InvalidArgumentException('The appointment time has passed. Contact the shop to cancel.');
        }
        $update = $db->prepare("UPDATE service_job SET job_status = 'cancelled' WHERE activity_id = ? AND job_status = 'booked'");
        $update->bind_param('i', $bookingId);
        $update->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// The handling shop starts a booking (booked -> open) or cancels it.
function shopBookingAction(int $operatorId, int $bookingId, string $action): string
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = lockVerifiedShop($operatorId)['shop_id'];
        $find = $db->prepare('SELECT j.job_status, j.bike_id, k.plate_number FROM service_job j
                              JOIN activity a ON a.activity_id = j.activity_id
                              JOIN bike k ON k.bike_id = j.bike_id
                              WHERE j.activity_id = ? AND a.handling_shop_id = ? AND a.customer_id IS NOT NULL
                              FOR UPDATE');
        $find->bind_param('ii', $bookingId, $shopId);
        $find->execute();
        $job = $find->get_result()->fetch_assoc();
        if (!$job) {
            throw new InvalidArgumentException('That booking does not belong to your shop.');
        }
        if ($job['job_status'] !== 'booked') {
            throw new InvalidArgumentException('Only booked appointments can be started or cancelled. This one is ' . $job['job_status'] . '.');
        }
        if ($action === 'start') {
            $bikeId = (int) $job['bike_id'];
            $open = $db->prepare("SELECT j.activity_id FROM service_job j
                                  JOIN activity a ON a.activity_id = j.activity_id
                                  WHERE j.bike_id = ? AND a.handling_shop_id = ? AND j.job_status = 'open' FOR UPDATE");
            $open->bind_param('ii', $bikeId, $shopId);
            $open->execute();
            if ($open->get_result()->fetch_row()) {
                throw new InvalidArgumentException($job['plate_number'] . ' already has an open job here. Complete that job first.');
            }
            $status = 'open';
        } elseif ($action === 'cancel') {
            $status = 'cancelled';
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        $update = $db->prepare("UPDATE service_job SET job_status = ? WHERE activity_id = ? AND job_status = 'booked'");
        $update->bind_param('si', $status, $bookingId);
        $update->execute();
        $db->commit();
        return $job['plate_number'];
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// A customer's bookings and the jobs they became, newest appointment first.
function customerBookings(int $customerId, int $limit = 100): array
{
    $stmt = db()->prepare('SELECT j.activity_id, j.job_status, j.appointment_at, j.problem_description, j.work_notes,
                                  j.cost, a.created_at, s.shop_name, s.shop_id, k.plate_number, m.model_name, b.brand_name
                           FROM service_job j
                           JOIN activity a ON a.activity_id = j.activity_id
                           JOIN shop s ON s.shop_id = a.handling_shop_id
                           JOIN bike k ON k.bike_id = j.bike_id
                           JOIN bike_model m ON m.bike_model_id = k.bike_model_id
                           JOIN brand b ON b.brand_id = m.brand_id
                           WHERE a.customer_id = ?
                           ORDER BY j.appointment_at DESC, j.activity_id DESC LIMIT ?');
    $stmt->bind_param('ii', $customerId, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
