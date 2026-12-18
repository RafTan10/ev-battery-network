<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

// The operator's session is the only source of shop ownership.
function operatorShop(int $operatorId, bool $lock = false): array
{
    $sql = 'SELECT shop_id, shop_name, area, street_address, latitude, longitude,
                   verification_status, shop_type, represented_brand_id
            FROM shop WHERE operator_id = ?';
    if ($lock) $sql .= ' FOR UPDATE';
    $stmt = db()->prepare($sql);
    $stmt->bind_param('i', $operatorId);
    $stmt->execute();
    $shop = $stmt->get_result()->fetch_assoc();
    if (!$shop) {
        throw new RuntimeException('No shop assigned.');
    }
    return $shop;
}
