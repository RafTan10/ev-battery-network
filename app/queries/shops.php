<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

function verifiedShops(?float $lat, ?float $lng, array $filters): array
{
    // POINT takes longitude first. MySQL returns metres, so divide by 1000.
    // The two ends of the antimeridian are the same point. MySQL excludes -180.
    if ($lng === -180.0) {
        $lng = 180.0;
    }

    $sql = "SELECT shop_id AS id, shop_name AS name, shop_type AS type, area,
                   latitude AS lat, longitude AS lng,
                   CASE WHEN ? IS NULL THEN NULL
                        ELSE ST_Distance_Sphere(
                            POINT(IF(longitude = -180, 180, longitude), latitude),
                            POINT(?, ?)
                        ) / 1000
                   END AS distance_km
            FROM shop
            WHERE verification_status = 'verified'";
    $values = [$lat, $lng, $lat];
    $types = 'ddd';

    // Only fixed SQL fragments are appended. All search values are bound below.
    if ($filters['q'] !== '') {
        $sql .= " AND LOCATE(?, shop_name) > 0";
        $types .= 's';
        $values[] = $filters['q'];
    }
    if ($filters['area'] !== '') {
        $sql .= " AND area = ?";
        $types .= 's';
        $values[] = $filters['area'];
    }
    if ($filters['shop_type'] !== '') {
        $sql .= " AND shop_type = ?";
        $types .= 's';
        $values[] = $filters['shop_type'];
    }
    if ($filters['service_id'] !== '') {
        $sql .= " AND EXISTS (SELECT 1 FROM offers o WHERE o.shop_id = shop.shop_id
                             AND o.service_type_id = ? AND o.is_available = 1)";
        $types .= 'i';
        $values[] = $filters['service_id'];
    }
    if ($filters['battery_model_id'] !== '') {
        $sql .= " AND EXISTS (SELECT 1 FROM stocks s WHERE s.shop_id = shop.shop_id
                             AND s.battery_model_id = ? AND s.quantity_on_hand > 0)";
        $types .= 'i';
        $values[] = $filters['battery_model_id'];
    }
    $sql .= " ORDER BY distance_km, shop_id";
    $statement = db()->prepare($sql);
    $statement->bind_param($types, ...$values);
    $statement->execute();
    $shops = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();

    // MySQLi returns DECIMAL columns as strings. The JSON contract uses numbers.
    foreach ($shops as $index => $shop) {
        $shops[$index]['lat'] = (float) $shop['lat'];
        $shops[$index]['lng'] = (float) $shop['lng'];
    }
    return $shops;
}

function filterOptions(): array
{
    $queries = [
        'area' => "SELECT DISTINCT area AS id, area AS label FROM shop
                   WHERE verification_status = 'verified' ORDER BY area",
        'service_id' => "SELECT service_type_id AS id, service_name AS label
                         FROM service_type ORDER BY service_name",
        'shop_type' => "SELECT DISTINCT shop_type AS id, shop_type AS label
                        FROM shop WHERE verification_status = 'verified' ORDER BY shop_type",
        'battery_model_id' => "SELECT battery_model_id AS id, model_number AS label
                               FROM battery_model ORDER BY model_number",
    ];
    $options = [];
    foreach ($queries as $field => $sql) {
        $stmt = db()->prepare($sql);
        $stmt->execute();
        $options[$field] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    return $options;
}
