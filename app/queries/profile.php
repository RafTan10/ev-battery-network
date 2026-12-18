<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';

function openingHours(int $shopId): array
{
    $stmt = db()->prepare('SELECT day_of_week, opens_at, closes_at
                           FROM shop_opening_hours WHERE shop_id = ?
                           ORDER BY day_of_week, opens_at');
    $stmt->bind_param('i', $shopId);
    $stmt->execute();
    $hours = array_fill(1, 7, '');
    foreach ($stmt->get_result() as $row) {
        $day = $row['day_of_week'];
        $start = preg_replace('/:00$/', '', $row['opens_at']);
        $end = preg_replace('/:00$/', '', $row['closes_at']);
        if ($hours[$day] !== '') $hours[$day] .= ', ';
        $hours[$day] .= "$start-$end";
    }
    return $hours;
}

function saveProfile(int $operatorId, array $data, array $intervals): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = operatorShop($operatorId, true)['shop_id'];
        $update = $db->prepare('UPDATE shop SET shop_name = ?, area = ?, street_address = ?,
                                latitude = ?, longitude = ? WHERE operator_id = ? AND shop_id = ?');
        $update->bind_param('sssddii', $data['shop_name'], $data['area'], $data['street_address'],
                            $data['latitude'], $data['longitude'], $operatorId, $shopId);
        $update->execute();

        $remove = $db->prepare('DELETE FROM shop_opening_hours WHERE shop_id = ?');
        $remove->bind_param('i', $shopId);
        $remove->execute();
        $insert = $db->prepare('INSERT INTO shop_opening_hours (shop_id, day_of_week, opens_at, closes_at)
                               VALUES (?, ?, ?, ?)');
        foreach ($intervals as [$day, $start, $end]) {
            $insert->bind_param('iiss', $shopId, $day, $start, $end);
            $insert->execute();
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
