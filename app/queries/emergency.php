<?php
declare(strict_types=1);
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/shop-details.php';

// #8 emergency requests, #28 routing to the nearest suitable shops and the
// emergency half of #20 (a shop accepts, dispatches and completes).
//
// A request is an activity with no handling shop yet plus an
// emergency_request row. Routing writes one routed_to row per candidate
// shop. The first candidate to accept becomes the handling shop; the
// routed_to UNIQUE (accepted_request_id) key allows only one acceptance.
// A battery delivery also gets its own battery_order (linked through
// emergency_request_id) so the sale, stock decrease and payment reuse #7.

const SERVICE_MECHANIC = 5;
const ROUTE_LIMIT = 3;        // shops per routing round
const ROUTE_MAX_KM = 20.0;    // ignore shops farther than this

// #28 The nearest suitable shops that have not been asked yet.
// Battery delivery: delivery offer available with a fee, and the battery in stock.
// Mechanic visit: mechanic offer available, and an official shop only for its own brand.
function suitableShops(mysqli $db, array $request, int $requestId): array
{
    $isBattery = $request['request_type'] === 'battery_delivery';
    $service = $isBattery ? SERVICE_DELIVERY : SERVICE_MECHANIC;
    $sql = "SELECT s.shop_id, s.shop_name,
                   ST_Distance_Sphere(POINT(s.longitude, s.latitude), POINT(?, ?)) / 1000 AS distance_km
            FROM shop s
            JOIN offers o ON o.shop_id = s.shop_id AND o.service_type_id = ? AND o.is_available = 1
            WHERE s.verification_status = 'verified'
              AND NOT EXISTS (SELECT 1 FROM routed_to r WHERE r.request_id = ? AND r.shop_id = s.shop_id)";
    if ($isBattery) {
        $sql .= " AND o.service_rate IS NOT NULL
                  AND EXISTS (SELECT 1 FROM stocks st WHERE st.shop_id = s.shop_id
                              AND st.battery_model_id = ? AND st.quantity_on_hand > 0)";
        $model = (int) $request['battery_model_id'];
    } else {
        $sql .= " AND (s.shop_type = 'Local'
                       OR s.represented_brand_id = (SELECT brand_id FROM bike_model WHERE bike_model_id = ?))";
        $model = (int) $request['bike_model_id'];
    }
    $sql .= ' HAVING distance_km <= ? ORDER BY distance_km, s.shop_id LIMIT ' . ROUTE_LIMIT;
    $stmt = $db->prepare($sql);
    $lng = (float) $request['longitude'];
    $lat = (float) $request['latitude'];
    $max = ROUTE_MAX_KM;
    $stmt->bind_param('ddiiid', $lng, $lat, $service, $requestId, $model, $max);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function insertRoutes(mysqli $db, int $requestId, array $shops): void
{
    $route = $db->prepare("INSERT INTO routed_to (request_id, shop_id, assignment_status) VALUES (?, ?, 'routed')");
    foreach ($shops as $shop) {
        $shopId = (int) $shop['shop_id'];
        $route->bind_param('ii', $requestId, $shopId);
        $route->execute();
    }
}

// #8 Create the request and route it in one transaction. Nothing is saved
// if no shop can help, so the customer is never left waiting on nobody.
function createEmergency(int $customerId, string $type, ?int $batteryModelId, ?int $bikeModelId,
                         float $lat, float $lng, DateTimeImmutable $now): array
{
    $db = db();
    $db->begin_transaction();
    try {
        if ($type === 'battery_delivery') {
            $check = $db->prepare('SELECT 1 FROM battery_model WHERE battery_model_id = ?');
            $check->bind_param('i', $batteryModelId);
            $bikeModelId = null;
        } else {
            $check = $db->prepare('SELECT 1 FROM bike_model WHERE bike_model_id = ?');
            $check->bind_param('i', $bikeModelId);
            $batteryModelId = null;
        }
        $check->execute();
        if (!$check->get_result()->fetch_row()) {
            throw new InvalidArgumentException($type === 'battery_delivery' ? 'Choose a battery from the list.' : 'Choose a bike model from the list.');
        }

        $createdAt = sqlTime($now);
        $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, ?, NULL)');
        $activity->bind_param('si', $createdAt, $customerId);
        $activity->execute();
        $requestId = $db->insert_id;

        $latText = number_format($lat, 6, '.', '');
        $lngText = number_format($lng, 6, '.', '');
        $insert = $db->prepare("INSERT INTO emergency_request (activity_id, request_type, latitude, longitude, request_status,
                                    bike_model_id, battery_model_id) VALUES (?, ?, ?, ?, 'pending', ?, ?)");
        $insert->bind_param('isssii', $requestId, $type, $latText, $lngText, $bikeModelId, $batteryModelId);
        $insert->execute();

        $request = ['request_type' => $type, 'latitude' => $latText, 'longitude' => $lngText,
                    'battery_model_id' => $batteryModelId, 'bike_model_id' => $bikeModelId];
        $shops = suitableShops($db, $request, $requestId);
        if (!$shops) {
            throw new InvalidArgumentException('No shop within ' . (int) ROUTE_MAX_KM . ' km can help with this right now'
                . ($type === 'battery_delivery' ? ' (none has this battery in stock with delivery available).' : ' (none offers a mechanic visit for this bike).'));
        }
        insertRoutes($db, $requestId, $shops);
        $db->commit();
        return [$requestId, $shops];
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Lock the customer's own request.
function lockOwnRequest(mysqli $db, int $customerId, int $requestId): array
{
    $stmt = $db->prepare('SELECT e.* FROM emergency_request e JOIN activity a ON a.activity_id = e.activity_id
                          WHERE e.activity_id = ? AND a.customer_id = ? FOR UPDATE');
    $stmt->bind_param('ii', $requestId, $customerId);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    if (!$request) {
        throw new InvalidArgumentException('That request is not on your account.');
    }
    return $request;
}

// #28 again: when every routed shop has declined, ask the next nearest ones.
function rerouteEmergency(int $customerId, int $requestId): array
{
    $db = db();
    $db->begin_transaction();
    try {
        $request = lockOwnRequest($db, $customerId, $requestId);
        if ($request['request_status'] !== 'pending') {
            throw new InvalidArgumentException('This request is no longer waiting for a shop.');
        }
        $open = $db->prepare("SELECT COUNT(*) FROM routed_to WHERE request_id = ? AND assignment_status = 'routed'");
        $open->bind_param('i', $requestId);
        $open->execute();
        if ((int) $open->get_result()->fetch_row()[0] > 0) {
            throw new InvalidArgumentException('Shops are still considering your request. Please wait for their answer.');
        }
        $shops = suitableShops($db, $request, $requestId);
        if (!$shops) {
            throw new InvalidArgumentException('No other nearby shop can help right now. You can cancel and try again later.');
        }
        insertRoutes($db, $requestId, $shops);
        $db->commit();
        return $shops;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function cancelOwnEmergency(int $customerId, int $requestId): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $request = lockOwnRequest($db, $customerId, $requestId);
        if ($request['request_status'] !== 'pending') {
            throw new InvalidArgumentException('A shop has already accepted this request. Contact the shop to change it.');
        }
        $update = $db->prepare("UPDATE emergency_request SET request_status = 'cancelled' WHERE activity_id = ?");
        $update->bind_param('i', $requestId);
        $update->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Lock a request together with this shop's route to it.
function lockRoutedRequest(mysqli $db, int $requestId, int $shopId): array
{
    $stmt = $db->prepare('SELECT e.*, a.customer_id, a.handling_shop_id, r.assignment_status
                          FROM emergency_request e
                          JOIN activity a ON a.activity_id = e.activity_id
                          JOIN routed_to r ON r.request_id = e.activity_id AND r.shop_id = ?
                          WHERE e.activity_id = ? FOR UPDATE');
    $stmt->bind_param('ii', $shopId, $requestId);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    if (!$request) {
        throw new InvalidArgumentException('That request was not sent to your shop.');
    }
    return $request;
}

// #20 A routed shop accepts. Recheck everything routing checked, because
// stock or services may have changed since. Then set the accepted route and
// the handling shop together, and for a battery create the linked sale.
function acceptEmergency(int $operatorId, int $requestId, DateTimeImmutable $now): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $shop = lockVerifiedShop($operatorId);
        $shopId = (int) $shop['shop_id'];
        $request = lockRoutedRequest($db, $requestId, $shopId);
        if ($request['request_status'] !== 'pending' || $request['assignment_status'] !== 'routed') {
            throw new InvalidArgumentException($request['request_status'] === 'cancelled'
                ? 'The customer cancelled this request.'
                : 'This request has already been taken or answered.');
        }

        $isBattery = $request['request_type'] === 'battery_delivery';
        $service = $isBattery ? SERVICE_DELIVERY : SERVICE_MECHANIC;
        $offer = $db->prepare('SELECT service_rate FROM offers WHERE shop_id = ? AND service_type_id = ? AND is_available = 1 FOR UPDATE');
        $offer->bind_param('ii', $shopId, $service);
        $offer->execute();
        $rate = $offer->get_result()->fetch_row();
        if (!$rate || ($isBattery && $rate[0] === null)) {
            throw new InvalidArgumentException($isBattery ? 'Your battery delivery service is not available. Turn it on under Services first.'
                                                          : 'Your mechanic visit service is not available. Turn it on under Services first.');
        }
        if (!$isBattery && $shop['shop_type'] === 'Official') {
            $brand = $db->prepare('SELECT brand_id FROM bike_model WHERE bike_model_id = ?');
            $brand->bind_param('i', $request['bike_model_id']);
            $brand->execute();
            if ((int) $brand->get_result()->fetch_row()[0] !== (int) $shop['represented_brand_id']) {
                throw new InvalidArgumentException('Official shops can only service their own brand.');
            }
        }

        // The UNIQUE accepted_request_id key makes a second acceptance fail here.
        $route = $db->prepare("UPDATE routed_to SET assignment_status = 'accepted' WHERE request_id = ? AND shop_id = ?");
        $route->bind_param('ii', $requestId, $shopId);
        $route->execute();
        $handler = $db->prepare('UPDATE activity SET handling_shop_id = ? WHERE activity_id = ? AND handling_shop_id IS NULL');
        $handler->bind_param('ii', $shopId, $requestId);
        $handler->execute();
        $status = $db->prepare("UPDATE emergency_request SET request_status = 'accepted' WHERE activity_id = ?");
        $status->bind_param('i', $requestId);
        $status->execute();

        if ($isBattery) {
            // The linked sale: same customer, shop and battery; the delivery fee is copied now.
            $createdAt = sqlTime($now);
            $customerId = (int) $request['customer_id'];
            $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, ?, ?)');
            $activity->bind_param('sii', $createdAt, $customerId, $shopId);
            $activity->execute();
            $orderId = $db->insert_id;
            $order = $db->prepare("INSERT INTO battery_order (activity_id, emergency_request_id, sales_channel, fulfillment_type,
                                       delivery_address, order_status, sale_completed_at, delivery_fee_charged)
                                   VALUES (?, ?, 'online', 'delivery', NULL, 'accepted', NULL, ?)");
            $order->bind_param('iis', $orderId, $requestId, $rate[0]);
            $order->execute();
            // insertOrderItems refuses if the battery is no longer in stock.
            insertOrderItems($db, $orderId, $shopId, [(int) $request['battery_model_id'] => 1], false);
        }
        $db->commit();
    } catch (mysqli_sql_exception $error) {
        $db->rollback();
        if ($error->getCode() === 1062) {
            throw new InvalidArgumentException('Another shop accepted this request first.');
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function declineEmergency(int $operatorId, int $requestId): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = (int) lockVerifiedShop($operatorId)['shop_id'];
        $request = lockRoutedRequest($db, $requestId, $shopId);
        if ($request['assignment_status'] !== 'routed' || $request['request_status'] !== 'pending') {
            throw new InvalidArgumentException('This request is no longer waiting for your answer.');
        }
        $route = $db->prepare("UPDATE routed_to SET assignment_status = 'declined' WHERE request_id = ? AND shop_id = ?");
        $route->bind_param('ii', $requestId, $shopId);
        $route->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function linkedOrderId(mysqli $db, int $requestId): ?int
{
    $stmt = $db->prepare('SELECT activity_id FROM battery_order WHERE emergency_request_id = ? FOR UPDATE');
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    return $row ? (int) $row[0] : null;
}

// #20 Steps after acceptance, for the handling shop only.
// Battery: accepted -> out_for_delivery -> delivered (sale completes).
// Mechanic: accepted -> dispatched -> completed (charge recorded).
// Either may be cancelled before it leaves the shop.
function progressEmergency(int $operatorId, int $requestId, string $action, ?string $method, ?string $charge,
                           DateTimeImmutable $now): string
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = (int) lockVerifiedShop($operatorId)['shop_id'];
        $request = lockRoutedRequest($db, $requestId, $shopId);
        if ((int) $request['handling_shop_id'] !== $shopId) {
            throw new InvalidArgumentException('Your shop is not handling this request.');
        }
        $isBattery = $request['request_type'] === 'battery_delivery';
        $status = $request['request_status'];
        $at = sqlTime($now);
        $orderId = $isBattery ? linkedOrderId($db, $requestId) : null;

        if ($action === 'dispatch' && $status === 'accepted') {
            $next = $isBattery ? 'out_for_delivery' : 'dispatched';
        } elseif ($action === 'complete' && $status === ($isBattery ? 'out_for_delivery' : 'dispatched')) {
            $next = $isBattery ? 'delivered' : 'completed';
            if (!array_key_exists((string) $method, PAYMENT_METHODS)) {
                throw new InvalidArgumentException('Choose how the customer paid.');
            }
            if ($isBattery) {
                decreaseStock($db, $orderId, $shopId);
                $amount = orderTotal($db, $orderId);
                $paidActivity = $orderId;   // the battery payment belongs to the sale
            } else {
                if ($charge === null) throw new InvalidArgumentException('Enter the charge for the visit.');
                $amount = $charge;
                $paidActivity = $requestId;
            }
            $payment = $db->prepare("INSERT INTO payment (activity_id, payment_method, payment_status, amount, recorded_at)
                                     VALUES (?, ?, 'settled', ?, ?)");
            $payment->bind_param('isss', $paidActivity, $method, $amount, $at);
            $payment->execute();
        } elseif ($action === 'cancel' && $status === 'accepted') {
            $next = 'cancelled';
        } else {
            throw new InvalidArgumentException('This request is ' . str_replace('_', ' ', $status) . ', so that step is not possible now.');
        }

        $update = $db->prepare('UPDATE emergency_request SET request_status = ? WHERE activity_id = ?');
        $update->bind_param('si', $next, $requestId);
        $update->execute();
        if ($orderId !== null) {
            // Keep the linked sale in step with the request.
            $orderStatus = $next === 'delivered' ? 'delivered' : ($next === 'cancelled' ? 'cancelled' : 'out_for_delivery');
            $completedAt = $next === 'delivered' ? $at : null;
            $order = $db->prepare('UPDATE battery_order SET order_status = ?, sale_completed_at = ? WHERE activity_id = ?');
            $order->bind_param('ssi', $orderStatus, $completedAt, $orderId);
            $order->execute();
        }
        $db->commit();
        return $next;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Requests with what they need, the handling shop and routing progress.
// $scope 'customer': the customer's own. $scope 'shop': those routed to the shop.
function emergencyList(string $scope, int $id, int $limit = 30): array
{
    $select = "SELECT e.activity_id, e.request_type, e.latitude, e.longitude, e.request_status, a.created_at,
                      bm.model_number AS battery, CONCAT(bb.brand_name, ' · ', km.model_name) AS bike,
                      hs.shop_name AS handling_shop, hs.shop_id AS handling_shop_id,
                      (SELECT COUNT(*) FROM routed_to r WHERE r.request_id = e.activity_id) AS routed,
                      (SELECT COUNT(*) FROM routed_to r WHERE r.request_id = e.activity_id AND r.assignment_status = 'declined') AS declined,
                      (SELECT o.activity_id FROM battery_order o WHERE o.emergency_request_id = e.activity_id) AS order_id";
    $from = " FROM emergency_request e
              JOIN activity a ON a.activity_id = e.activity_id
              LEFT JOIN battery_model bm ON bm.battery_model_id = e.battery_model_id
              LEFT JOIN bike_model km ON km.bike_model_id = e.bike_model_id
              LEFT JOIN brand bb ON bb.brand_id = km.brand_id
              LEFT JOIN shop hs ON hs.shop_id = a.handling_shop_id";
    if ($scope === 'customer') {
        $sql = $select . $from . ' WHERE a.customer_id = ? ORDER BY a.created_at DESC, e.activity_id DESC LIMIT ?';
    } else {
        // The shop sees its route status, distance and the customer's phone.
        $sql = $select . ", r.assignment_status, u.phone_number AS customer_phone,
                  ST_Distance_Sphere(POINT(s.longitude, s.latitude), POINT(e.longitude, e.latitude)) / 1000 AS distance_km"
             . $from . " JOIN routed_to r ON r.request_id = e.activity_id AND r.shop_id = ?
                         JOIN shop s ON s.shop_id = r.shop_id
                         JOIN user_account u ON u.user_id = a.customer_id
                         ORDER BY a.created_at DESC, e.activity_id DESC LIMIT ?";
    }
    $stmt = db()->prepare($sql);
    $stmt->bind_param('ii', $id, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Names of the shops a request was sent to, for the customer.
function routedShops(int $requestId): array
{
    $stmt = db()->prepare('SELECT s.shop_name, r.assignment_status FROM routed_to r JOIN shop s ON s.shop_id = r.shop_id
                           WHERE r.request_id = ? ORDER BY s.shop_name');
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
