<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/shop-details.php';
require_once __DIR__ . '/../operator-tools.php';

// #21 A walk-in battery swap is an activity plus a battery_swap row with the
// same ID. The row stores the time and the swap_rate version in force then,
// so the fee is a lookup, never a copied number. The schema records no plate
// or battery for a swap, so stock is not changed here.

function recordSwap(int $operatorId, DateTimeImmutable $now): array
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = lockVerifiedShop($operatorId)['shop_id'];

        $offer = $db->prepare('SELECT is_available FROM offers
                               WHERE shop_id = ? AND service_type_id = ? FOR UPDATE');
        $service = SERVICE_SWAP;
        $offer->bind_param('ii', $shopId, $service);
        $offer->execute();
        $row = $offer->get_result()->fetch_assoc();
        if (!$row || !$row['is_available']) {
            throw new InvalidArgumentException('Battery swap is not available at your shop. Turn it on under Services first.');
        }

        $swappedAt = sqlTime($now);
        $rate = currentSwapRate($swappedAt);
        if (!$rate) {
            throw new InvalidArgumentException('No swap fee is in force yet. Ask the admin to set one.');
        }

        $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, NULL, ?)');
        $activity->bind_param('si', $swappedAt, $shopId);
        $activity->execute();
        $activityId = $db->insert_id;

        $swap = $db->prepare('INSERT INTO battery_swap (activity_id, swapped_at, rate_effective_from) VALUES (?, ?, ?)');
        $swap->bind_param('iss', $activityId, $swappedAt, $rate['effective_from']);
        $swap->execute();
        $db->commit();
        return ['activity_id' => $activityId, 'flat_fee' => $rate['flat_fee']];
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Recent swaps at this shop, each joined to the fee version it used.
function recentSwaps(int $shopId, int $limit = 25): array
{
    $stmt = db()->prepare('SELECT s.activity_id, s.swapped_at, r.flat_fee
                           FROM battery_swap s
                           JOIN activity a ON a.activity_id = s.activity_id
                           JOIN swap_rate r ON r.effective_from = s.rate_effective_from
                           WHERE a.handling_shop_id = ?
                           ORDER BY s.swapped_at DESC, s.activity_id DESC LIMIT ?');
    $stmt->bind_param('ii', $shopId, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Count and total for one Dhaka calendar day.
function swapDayTotal(int $shopId, string $dayStart, string $dayEnd): array
{
    $stmt = db()->prepare('SELECT COUNT(*) AS swaps, COALESCE(SUM(r.flat_fee), 0.00) AS total
                           FROM battery_swap s
                           JOIN activity a ON a.activity_id = s.activity_id
                           JOIN swap_rate r ON r.effective_from = s.rate_effective_from
                           WHERE a.handling_shop_id = ? AND s.swapped_at >= ? AND s.swapped_at < ?');
    $stmt->bind_param('iss', $shopId, $dayStart, $dayEnd);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}
