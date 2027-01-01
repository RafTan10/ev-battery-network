<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

// #11 A customer's history covers everything linked to their account:
// battery orders (online, emergency and counter sales with their phone),
// service bookings, emergency requests and the payments on those activities.
// Walk-in work recorded only by plate at a shop is not linked to an account.

function customerPayments(int $customerId, int $limit = 200): array
{
    $stmt = db()->prepare("SELECT p.payment_id, p.payment_method, p.payment_status, p.amount, p.recorded_at,
                                  a.activity_id, s.shop_name,
                                  CASE WHEN o.activity_id IS NOT NULL AND o.emergency_request_id IS NOT NULL THEN 'emergency_order'
                                       WHEN o.activity_id IS NOT NULL THEN 'order'
                                       WHEN e.activity_id IS NOT NULL THEN 'emergency'
                                       WHEN j.activity_id IS NOT NULL THEN 'booking'
                                       ELSE 'other' END AS kind,
                                  o.emergency_request_id
                           FROM payment p
                           JOIN activity a ON a.activity_id = p.activity_id
                           LEFT JOIN shop s ON s.shop_id = a.handling_shop_id
                           LEFT JOIN battery_order o ON o.activity_id = a.activity_id
                           LEFT JOIN emergency_request e ON e.activity_id = a.activity_id
                           LEFT JOIN service_job j ON j.activity_id = a.activity_id
                           WHERE a.customer_id = ?
                           ORDER BY p.recorded_at DESC, p.payment_id DESC LIMIT ?");
    $stmt->bind_param('ii', $customerId, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Paid, pending and failed totals over all the customer's payments.
function customerPaymentTotals(int $customerId): array
{
    $stmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN p.payment_status = 'settled' THEN p.amount END), 0.00) AS settled,
                                  COALESCE(SUM(CASE WHEN p.payment_status = 'pending' THEN p.amount END), 0.00) AS pending,
                                  COUNT(*) AS payments
                           FROM payment p JOIN activity a ON a.activity_id = p.activity_id
                           WHERE a.customer_id = ?");
    $stmt->bind_param('i', $customerId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}
