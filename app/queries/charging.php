<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/shop-details.php';
require_once __DIR__ . '/../operator-tools.php';

// #18 A walk-in charging session is an activity (the shared parent of all
// transactions) plus a charging_session subtype row with the same activity_id.
// The shop comes from activity.handling_shop_id. A walk-in has no customer.
// MySQL generates total_cost from the elapsed seconds and the applied rate.

function startCharging(int $operatorId, string $plate, DateTimeImmutable $now): int
{
    $db = db();
    $db->begin_transaction();
    try {
        // Locking the shop row makes simultaneous starts at one shop run one at a time.
        $shopId = lockVerifiedShop($operatorId)['shop_id'];

        // Lock the Charging offer so the rate cannot change while it is copied.
        $offer = $db->prepare('SELECT is_available, service_rate FROM offers
                               WHERE shop_id = ? AND service_type_id = ? FOR UPDATE');
        $service = SERVICE_CHARGING;
        $offer->bind_param('ii', $shopId, $service);
        $offer->execute();
        $row = $offer->get_result()->fetch_assoc();
        if (!$row || !$row['is_available'] || $row['service_rate'] === null) {
            throw new InvalidArgumentException('Charging is not available at your shop. Turn it on under Services first.');
        }

        $active = $db->prepare('SELECT c.activity_id FROM charging_session c
                                JOIN activity a ON a.activity_id = c.activity_id
                                WHERE a.handling_shop_id = ? AND c.plate_number = ? AND c.ended_at IS NULL
                                FOR UPDATE');
        $active->bind_param('is', $shopId, $plate);
        $active->execute();
        if ($active->get_result()->fetch_row()) {
            throw new InvalidArgumentException("$plate is already charging here. Finish that session first.");
        }

        $startedAt = sqlTime($now);
        $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, NULL, ?)');
        $activity->bind_param('si', $startedAt, $shopId);
        $activity->execute();
        $activityId = $db->insert_id;

        // The applied rate is a copy, so later rate changes do not alter this session.
        $session = $db->prepare('INSERT INTO charging_session
                                     (activity_id, plate_number, started_at, ended_at, hourly_rate_applied)
                                 VALUES (?, ?, ?, NULL, ?)');
        $session->bind_param('isss', $activityId, $plate, $startedAt, $row['service_rate']);
        $session->execute();
        $db->commit();
        return $activityId;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Finishing does not need an available offer, so a session started before
// charging was turned off can still be closed.
function finishCharging(int $operatorId, int $activityId, DateTimeImmutable $endedAt, DateTimeImmutable $now): array
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = lockVerifiedShop($operatorId)['shop_id'];
        $find = $db->prepare('SELECT c.started_at, c.ended_at FROM charging_session c
                              JOIN activity a ON a.activity_id = c.activity_id
                              WHERE c.activity_id = ? AND a.handling_shop_id = ? FOR UPDATE');
        $find->bind_param('ii', $activityId, $shopId);
        $find->execute();
        $session = $find->get_result()->fetch_assoc();
        if (!$session) {
            throw new InvalidArgumentException('That charging session does not belong to your shop.');
        }
        if ($session['ended_at'] !== null) {
            throw new InvalidArgumentException('That session has already been finished.');
        }
        $end = sqlTime($endedAt);
        if ($end < $session['started_at']) {
            throw new InvalidArgumentException('The end time cannot be before the start time.');
        }
        if ($endedAt > $now->modify('+1 minute')) {
            throw new InvalidArgumentException('The end time cannot be in the future.');
        }

        $update = $db->prepare('UPDATE charging_session SET ended_at = ? WHERE activity_id = ? AND ended_at IS NULL');
        $update->bind_param('si', $end, $activityId);
        $update->execute();

        $result = $db->prepare('SELECT plate_number, TIMESTAMPDIFF(SECOND, started_at, ended_at) AS seconds,
                                       hourly_rate_applied, total_cost
                                FROM charging_session WHERE activity_id = ?');
        $result->bind_param('i', $activityId);
        $result->execute();
        $summary = $result->get_result()->fetch_assoc();
        $db->commit();
        return $summary;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function activeCharging(int $shopId, DateTimeImmutable $now): array
{
    $current = sqlTime($now);
    $stmt = db()->prepare('SELECT c.activity_id, c.plate_number, c.started_at, c.hourly_rate_applied,
                                  TIMESTAMPDIFF(SECOND, c.started_at, ?) AS seconds
                           FROM charging_session c
                           JOIN activity a ON a.activity_id = c.activity_id
                           WHERE a.handling_shop_id = ? AND c.ended_at IS NULL
                           ORDER BY c.started_at, c.activity_id');
    $stmt->bind_param('si', $current, $shopId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function recentCharging(int $shopId, int $limit = 20): array
{
    $stmt = db()->prepare('SELECT c.activity_id, c.plate_number, c.started_at, c.ended_at,
                                  TIMESTAMPDIFF(SECOND, c.started_at, c.ended_at) AS seconds,
                                  c.hourly_rate_applied, c.total_cost
                           FROM charging_session c
                           JOIN activity a ON a.activity_id = c.activity_id
                           WHERE a.handling_shop_id = ? AND c.ended_at IS NOT NULL
                           ORDER BY c.ended_at DESC, c.activity_id DESC LIMIT ?');
    $stmt->bind_param('ii', $shopId, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function showDuration(int $seconds): string
{
    $minutes = intdiv(max(0, $seconds), 60);
    return intdiv($minutes, 60) . ' h ' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) . ' min';
}
