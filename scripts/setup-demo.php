<?php
// One-time, local setup. Only disabled fictional seed accounts can be enabled.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../app/db.php';
$db = db();
$stmt = $db->prepare("UPDATE user_account SET phone_number = ?, password_hash = ?
                      WHERE user_id = ? AND phone_number = ? AND password_hash = '!disabled'");
foreach ([1, 11, 12, 13, 14, 15, 16, 17] as $id) {
    $original = $id === 1 ? 'demo-admin' : 'demo-operator-' . $id;
    $phone = '010' . str_pad((string) $id, 8, '0', STR_PAD_LEFT);
    $password = bin2hex(random_bytes(10));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt->bind_param('ssis', $phone, $hash, $id, $original);
    $stmt->execute();
    if ($stmt->affected_rows === 1) {
        echo "$id $phone $password $original\n";
    }
}
