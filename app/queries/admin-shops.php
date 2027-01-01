<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

// #23 Shop verification. The shop table's CHECK constraint allows only two
// shapes: pending with no type, brand or verifier, or verified with a type,
// a verifier and a brand exactly when the type is Official.

function pendingShops(): array
{
    return db()->query("SELECT s.shop_id, s.shop_name, s.area, s.street_address, u.phone_number
                        FROM shop s
                        JOIN user_account u ON u.user_id = s.operator_id
                        WHERE s.verification_status = 'pending'
                        ORDER BY s.shop_id")->fetch_all(MYSQLI_ASSOC);
}

function verifiedShops(): array
{
    return db()->query("SELECT s.shop_id, s.shop_name, s.area, s.shop_type, b.brand_name
                        FROM shop s
                        LEFT JOIN brand b ON b.brand_id = s.represented_brand_id
                        WHERE s.verification_status = 'verified'
                        ORDER BY s.shop_id")->fetch_all(MYSQLI_ASSOC);
}

function allBrands(): array
{
    return db()->query('SELECT brand_id, brand_name FROM brand ORDER BY brand_name')->fetch_all(MYSQLI_ASSOC);
}

// Approve one pending shop. $brandId is required for Official and must be null for Local.
function approveShop(int $adminId, int $shopId, string $type, ?int $brandId): string
{
    $db = db();
    $db->begin_transaction();
    try {
        $find = $db->prepare('SELECT shop_name, verification_status FROM shop WHERE shop_id = ? FOR UPDATE');
        $find->bind_param('i', $shopId);
        $find->execute();
        $shop = $find->get_result()->fetch_assoc();
        if (!$shop) {
            throw new InvalidArgumentException('That shop does not exist.');
        }
        if ($shop['verification_status'] !== 'pending') {
            throw new InvalidArgumentException($shop['shop_name'] . ' is already verified. Type and brand cannot be changed after approval.');
        }

        if ($type === 'Official') {
            $brand = $db->prepare('SELECT brand_id FROM brand WHERE brand_id = ?');
            $brand->bind_param('i', $brandId);
            $brand->execute();
            if (!$brand->get_result()->fetch_row()) {
                throw new InvalidArgumentException('Choose the brand this official shop represents.');
            }
            // An official shop may hold only its own brand. Refuse if earlier stock breaks that.
            $other = $db->prepare('SELECT 1 FROM stocks st JOIN battery_model m ON m.battery_model_id = st.battery_model_id
                                   WHERE st.shop_id = ? AND (m.brand_id IS NULL OR m.brand_id <> ?) LIMIT 1');
            $other->bind_param('ii', $shopId, $brandId);
            $other->execute();
            if ($other->get_result()->fetch_row()) {
                throw new InvalidArgumentException('This shop already lists batteries from another brand, so it cannot be approved as an official shop of this brand.');
            }
        }

        $update = $db->prepare("UPDATE shop
                                SET verification_status = 'verified', shop_type = ?,
                                    represented_brand_id = ?, verified_by_admin_id = ?
                                WHERE shop_id = ? AND verification_status = 'pending'");
        $update->bind_param('siii', $type, $brandId, $adminId, $shopId);
        $update->execute();
        $db->commit();
        return $shop['shop_name'];
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
