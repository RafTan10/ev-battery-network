<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

function createCustomer(string $phone, string $password): void
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $db = db();
    $db->begin_transaction();
    try {
        $user = $db->prepare('INSERT INTO user_account (phone_number, password_hash) VALUES (?, ?)');
        $user->bind_param('ss', $phone, $hash);
        $user->execute();
        $id = $db->insert_id;
        $customer = $db->prepare('INSERT INTO customer (user_id) VALUES (?)');
        $customer->bind_param('i', $id);
        $customer->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function findAccount(string $phone): ?array
{
    // Reject accounts with no role or conflicting roles.
    $sql = "SELECT u.user_id, u.password_hash,
                   CASE WHEN c.user_id IS NOT NULL THEN 'customer'
                        WHEN o.user_id IS NOT NULL THEN 'shop_operator'
                        ELSE 'admin' END AS role_name
            FROM user_account u
            LEFT JOIN customer c ON c.user_id = u.user_id
            LEFT JOIN shop_operator o ON o.user_id = u.user_id
            LEFT JOIN admin a ON a.user_id = u.user_id
            WHERE u.phone_number = ?
              AND (c.user_id IS NOT NULL) + (o.user_id IS NOT NULL) + (a.user_id IS NOT NULL) = 1";
    $stmt = db()->prepare($sql);
    $stmt->bind_param('s', $phone);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}
