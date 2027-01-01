<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/../operator-tools.php';

// Battery sales (#7, #17, #20) with tracking (#9), automatic stock
// decrease (#27) and warranty dates (#29).
//
// An order is an activity plus a battery_order row with the same ID, one
// order_item per battery model, and one payment row. Each item stores the
// price and warranty at the time of ordering, so catalog changes never alter
// an order. Stock goes down only when the sale completes, in one transaction
// that is refused as a whole if any battery is short. Payments are a dummy:
// cash, bKash or Nagad is only a label, with no real payment service.

// Online orders move through these steps. Each action is allowed only from
// the listed status, and only for the listed fulfillment type.
const ORDER_ACTIONS = [
    'accept'    => ['from' => ['pending'],              'to' => 'accepted',         'type' => null],
    'ready'     => ['from' => ['accepted'],             'to' => 'ready',            'type' => 'pickup'],
    'dispatch'  => ['from' => ['accepted'],             'to' => 'out_for_delivery', 'type' => 'delivery'],
    'collected' => ['from' => ['ready'],                'to' => 'collected',        'type' => 'pickup'],
    'delivered' => ['from' => ['out_for_delivery'],     'to' => 'delivered',        'type' => 'delivery'],
    'cancel'    => ['from' => ['pending', 'accepted'],  'to' => 'cancelled',        'type' => null],
];

// Batteries a verified shop can sell now: stocked with at least one unit.
function sellableStock(int $shopId): array
{
    $stmt = db()->prepare("SELECT m.battery_model_id, m.model_number, m.voltage_v, m.capacity_ah, m.chemistry,
                                  m.list_price, m.warranty_months, m.origin_label, b.brand_name, st.quantity_on_hand
                           FROM stocks st
                           JOIN shop s ON s.shop_id = st.shop_id AND s.verification_status = 'verified'
                           JOIN battery_model m ON m.battery_model_id = st.battery_model_id
                           LEFT JOIN brand b ON b.brand_id = m.brand_id
                           WHERE st.shop_id = ? AND st.quantity_on_hand > 0
                           ORDER BY m.model_number");
    $stmt->bind_param('i', $shopId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// The shop's delivery offer, or null if it does not deliver right now.
function deliveryRate(int $shopId): ?string
{
    $stmt = db()->prepare('SELECT service_rate FROM offers
                           WHERE shop_id = ? AND service_type_id = ? AND is_available = 1 AND service_rate IS NOT NULL');
    $service = SERVICE_DELIVERY;
    $stmt->bind_param('ii', $shopId, $service);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    return $row ? $row[0] : null;
}

// Insert the order lines with copied price and warranty. $stockLock adds
// FOR UPDATE when the stock rows are about to be decreased (counter sales).
function insertOrderItems(mysqli $db, int $orderId, int $shopId, array $lines, bool $stockLock): void
{
    $read = $db->prepare('SELECT st.quantity_on_hand, m.model_number, m.list_price, m.warranty_months
                          FROM stocks st JOIN battery_model m ON m.battery_model_id = st.battery_model_id
                          WHERE st.shop_id = ? AND st.battery_model_id = ?' . ($stockLock ? ' FOR UPDATE' : ''));
    $insert = $db->prepare('INSERT INTO order_item (order_id, line_no, battery_model_id, quantity, unit_price, warranty_months_applied)
                            VALUES (?, ?, ?, ?, ?, ?)');
    $lineNo = 0;
    foreach ($lines as $modelId => $units) {
        $read->bind_param('ii', $shopId, $modelId);
        $read->execute();
        $stock = $read->get_result()->fetch_assoc();
        if (!$stock) {
            throw new InvalidArgumentException('One of the chosen batteries is not sold at this shop.');
        }
        if ((int) $stock['quantity_on_hand'] < $units) {
            throw new InvalidArgumentException('Only ' . (int) $stock['quantity_on_hand'] . ' of ' . $stock['model_number'] . ' in stock.');
        }
        $lineNo++;
        $warranty = (int) $stock['warranty_months'];
        $insert->bind_param('iiiisi', $orderId, $lineNo, $modelId, $units, $stock['list_price'], $warranty);
        $insert->execute();
    }
}

// The total from the order_total view: sum of quantity x unit_price plus the delivery fee.
function orderTotal(mysqli $db, int $orderId): string
{
    $stmt = $db->prepare('SELECT total_amount FROM order_total WHERE order_id = ?');
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    return $stmt->get_result()->fetch_row()[0];
}

// #27 Decrease stock for every line. The WHERE clause only matches when
// enough units remain, so a shortage changes 0 rows and the caller rolls
// back the entire sale.
function decreaseStock(mysqli $db, int $orderId, int $shopId): void
{
    $items = $db->prepare('SELECT i.battery_model_id, i.quantity, m.model_number FROM order_item i
                           JOIN battery_model m ON m.battery_model_id = i.battery_model_id
                           WHERE i.order_id = ? ORDER BY i.line_no');
    $items->bind_param('i', $orderId);
    $items->execute();
    $lines = $items->get_result()->fetch_all(MYSQLI_ASSOC);
    $update = $db->prepare('UPDATE stocks SET quantity_on_hand = quantity_on_hand - ?
                            WHERE shop_id = ? AND battery_model_id = ? AND quantity_on_hand >= ?');
    foreach ($lines as $item) {
        $units = (int) $item['quantity'];
        $modelId = (int) $item['battery_model_id'];
        $update->bind_param('iiii', $units, $shopId, $modelId, $units);
        $update->execute();
        if ($update->affected_rows !== 1) {
            throw new InvalidArgumentException('Not enough ' . $item['model_number'] . ' in stock to complete this sale. Restock it or cancel the order.');
        }
    }
}

// #7 A customer orders from one verified shop. Nothing is reserved yet.
function placeOnlineOrder(int $customerId, int $shopId, array $lines, string $fulfillment,
                          ?string $address, string $method, DateTimeImmutable $now): int
{
    $db = db();
    $db->begin_transaction();
    try {
        $shop = $db->prepare("SELECT shop_id FROM shop WHERE shop_id = ? AND verification_status = 'verified' FOR SHARE");
        $shop->bind_param('i', $shopId);
        $shop->execute();
        if (!$shop->get_result()->fetch_row()) {
            throw new InvalidArgumentException('This shop is not taking orders.');
        }
        $fee = '0.00';
        if ($fulfillment === 'delivery') {
            $fee = deliveryRate($shopId);
            if ($fee === null) {
                throw new InvalidArgumentException('This shop is not delivering right now. Choose store pickup.');
            }
        }

        $createdAt = sqlTime($now);
        $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, ?, ?)');
        $activity->bind_param('sii', $createdAt, $customerId, $shopId);
        $activity->execute();
        $orderId = $db->insert_id;

        $order = $db->prepare("INSERT INTO battery_order (activity_id, emergency_request_id, sales_channel, fulfillment_type,
                                   delivery_address, order_status, sale_completed_at, delivery_fee_charged)
                               VALUES (?, NULL, 'online', ?, ?, 'pending', NULL, ?)");
        $order->bind_param('isss', $orderId, $fulfillment, $address, $fee);
        $order->execute();
        insertOrderItems($db, $orderId, $shopId, $lines, false);

        // Dummy payment: recorded now as pending, settled at handover.
        $total = orderTotal($db, $orderId);
        $payment = $db->prepare("INSERT INTO payment (activity_id, payment_method, payment_status, amount, recorded_at)
                                 VALUES (?, ?, 'pending', ?, ?)");
        $payment->bind_param('isss', $orderId, $method, $total, $createdAt);
        $payment->execute();
        $db->commit();
        return $orderId;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// #17 A counter sale is complete at once: stock goes down and the payment
// is settled in the same transaction. $customerId is null for a walk-in.
function recordCounterSale(int $operatorId, array $lines, string $method, ?int $customerId, DateTimeImmutable $now): int
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = (int) lockVerifiedShop($operatorId)['shop_id'];
        $soldAt = sqlTime($now);
        $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, ?, ?)');
        $activity->bind_param('sii', $soldAt, $customerId, $shopId);
        $activity->execute();
        $orderId = $db->insert_id;

        $order = $db->prepare("INSERT INTO battery_order (activity_id, emergency_request_id, sales_channel, fulfillment_type,
                                   delivery_address, order_status, sale_completed_at, delivery_fee_charged)
                               VALUES (?, NULL, 'counter', 'pickup', NULL, 'completed', ?, 0.00)");
        $order->bind_param('is', $orderId, $soldAt);
        $order->execute();
        insertOrderItems($db, $orderId, $shopId, $lines, true);
        decreaseStock($db, $orderId, $shopId);

        $total = orderTotal($db, $orderId);
        $payment = $db->prepare("INSERT INTO payment (activity_id, payment_method, payment_status, amount, recorded_at)
                                 VALUES (?, ?, 'settled', ?, ?)");
        $payment->bind_param('isss', $orderId, $method, $total, $soldAt);
        $payment->execute();
        $db->commit();
        return $orderId;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Lock one online order of this shop for a status change.
function lockShopOrder(mysqli $db, int $orderId, int $shopId): array
{
    $stmt = $db->prepare("SELECT o.order_status, o.fulfillment_type FROM battery_order o
                          JOIN activity a ON a.activity_id = o.activity_id
                          WHERE o.activity_id = ? AND a.handling_shop_id = ? AND o.sales_channel = 'online'
                            AND o.emergency_request_id IS NULL
                          FOR UPDATE");
    $stmt->bind_param('ii', $orderId, $shopId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    if (!$order) {
        // Emergency deliveries move only through the emergency page, so the
        // request and its linked sale always change together.
        throw new InvalidArgumentException('That order does not belong to your shop, or it is an emergency delivery handled on the Emergency requests page.');
    }
    return $order;
}

function setPaymentStatus(mysqli $db, int $orderId, string $status, string $at): void
{
    $stmt = $db->prepare("UPDATE payment SET payment_status = ?, recorded_at = ?
                          WHERE activity_id = ? AND payment_status = 'pending'");
    $stmt->bind_param('ssi', $status, $at, $orderId);
    $stmt->execute();
}

// #20 The operator moves an online order one step. Collected and delivered
// complete the sale: stock goes down, sale_completed_at is set once and the
// dummy payment is settled. Cancelling marks the pending payment as failed.
function advanceOrder(int $operatorId, int $orderId, string $action, DateTimeImmutable $now): string
{
    $rule = ORDER_ACTIONS[$action] ?? null;
    if (!$rule) {
        throw new InvalidArgumentException('Choose an action.');
    }
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = (int) lockVerifiedShop($operatorId)['shop_id'];
        $order = lockShopOrder($db, $orderId, $shopId);
        if (!in_array($order['order_status'], $rule['from'], true)
            || ($rule['type'] !== null && $rule['type'] !== $order['fulfillment_type'])) {
            throw new InvalidArgumentException('This order is ' . str_replace('_', ' ', $order['order_status']) . ', so that step is not possible now.');
        }
        $at = sqlTime($now);
        $completes = in_array($rule['to'], ['collected', 'delivered'], true);
        if ($completes) {
            decreaseStock($db, $orderId, $shopId);
            setPaymentStatus($db, $orderId, 'settled', $at);
        } elseif ($rule['to'] === 'cancelled') {
            setPaymentStatus($db, $orderId, 'failed', $at);
        }
        $completedAt = $completes ? $at : null;
        $update = $db->prepare('UPDATE battery_order SET order_status = ?, sale_completed_at = COALESCE(?, sale_completed_at)
                                WHERE activity_id = ?');
        $update->bind_param('ssi', $rule['to'], $completedAt, $orderId);
        $update->execute();
        $db->commit();
        return $rule['to'];
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// A customer may cancel only while the shop has not accepted yet.
function cancelOwnOrder(int $customerId, int $orderId, DateTimeImmutable $now): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $stmt = $db->prepare("SELECT o.order_status FROM battery_order o JOIN activity a ON a.activity_id = o.activity_id
                              WHERE o.activity_id = ? AND a.customer_id = ? AND o.sales_channel = 'online'
                                AND o.emergency_request_id IS NULL FOR UPDATE");
        $stmt->bind_param('ii', $orderId, $customerId);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        if (!$order) {
            throw new InvalidArgumentException('That order is not on your account.');
        }
        if ($order['order_status'] !== 'pending') {
            throw new InvalidArgumentException('The shop has already accepted this order. Contact the shop to change it.');
        }
        setPaymentStatus($db, $orderId, 'failed', sqlTime($now));
        $update = $db->prepare("UPDATE battery_order SET order_status = 'cancelled' WHERE activity_id = ?");
        $update->bind_param('i', $orderId);
        $update->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Order summaries. $scope is 'customer' or 'shop'; $id is that customer or shop.
function orderList(string $scope, int $id, array $statuses, int $limit = 30): array
{
    $column = $scope === 'customer' ? 'a.customer_id' : 'a.handling_shop_id';
    $marks = implode(',', array_fill(0, count($statuses), '?'));
    $stmt = db()->prepare("SELECT o.activity_id, o.sales_channel, o.fulfillment_type, o.order_status, o.delivery_address,
                                  o.emergency_request_id,
                                  o.delivery_fee_charged, o.sale_completed_at, a.created_at, s.shop_name,
                                  t.total_amount, p.payment_method, p.payment_status, u.phone_number AS customer_phone,
                                  (SELECT GROUP_CONCAT(CONCAT(i.quantity, ' x ', m.model_number) ORDER BY i.line_no SEPARATOR ', ')
                                   FROM order_item i JOIN battery_model m ON m.battery_model_id = i.battery_model_id
                                   WHERE i.order_id = o.activity_id) AS items
                           FROM battery_order o
                           JOIN activity a ON a.activity_id = o.activity_id
                           JOIN shop s ON s.shop_id = a.handling_shop_id
                           LEFT JOIN order_total t ON t.order_id = o.activity_id
                           LEFT JOIN payment p ON p.activity_id = o.activity_id
                           LEFT JOIN user_account u ON u.user_id = a.customer_id
                           WHERE $column = ? AND o.order_status IN ($marks)
                           ORDER BY a.created_at DESC, o.activity_id DESC LIMIT ?");
    $types = 'i' . str_repeat('s', count($statuses)) . 'i';
    $stmt->bind_param($types, $id, ...array_merge($statuses, [$limit]));
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// One order, only if it belongs to this customer or shop.
function orderDetail(string $scope, int $id, int $orderId): ?array
{
    $column = $scope === 'customer' ? 'a.customer_id' : 'a.handling_shop_id';
    $stmt = db()->prepare("SELECT o.activity_id, o.sales_channel, o.fulfillment_type, o.order_status, o.delivery_address,
                                  o.emergency_request_id,
                                  o.delivery_fee_charged, o.sale_completed_at, a.created_at, s.shop_id, s.shop_name,
                                  s.street_address, s.area, t.total_amount, p.payment_method, p.payment_status,
                                  u.phone_number AS customer_phone
                           FROM battery_order o
                           JOIN activity a ON a.activity_id = o.activity_id
                           JOIN shop s ON s.shop_id = a.handling_shop_id
                           LEFT JOIN order_total t ON t.order_id = o.activity_id
                           LEFT JOIN payment p ON p.activity_id = o.activity_id
                           LEFT JOIN user_account u ON u.user_id = a.customer_id
                           WHERE o.activity_id = ? AND $column = ?");
    $stmt->bind_param('ii', $orderId, $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// #29 Lines with their warranty end date from the order_item_warranty view:
// the sale date plus the warranty months copied at ordering. NULL until sold.
function orderItems(int $orderId): array
{
    $stmt = db()->prepare("SELECT i.line_no, i.quantity, i.unit_price, i.warranty_months_applied,
                                  (i.quantity * i.unit_price) AS line_total, m.model_number,
                                  COALESCE(b.brand_name, 'Local') AS brand_name, w.warranty_end_date
                           FROM order_item i
                           JOIN battery_model m ON m.battery_model_id = i.battery_model_id
                           LEFT JOIN brand b ON b.brand_id = m.brand_id
                           LEFT JOIN order_item_warranty w ON w.order_id = i.order_id AND w.line_no = i.line_no
                           WHERE i.order_id = ? ORDER BY i.line_no");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Customer account for an optional counter-sale phone number.
function customerByPhone(string $phone): ?int
{
    $stmt = db()->prepare('SELECT c.user_id FROM user_account u JOIN customer c ON c.user_id = u.user_id WHERE u.phone_number = ?');
    $stmt->bind_param('s', $phone);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    return $row ? (int) $row[0] : null;
}
