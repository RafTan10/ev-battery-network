<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/shop-details.php';
require_once __DIR__ . '/../operator-tools.php';

// #14 An offers row is keyed by (shop_id, service_type_id). No row means the
// shop does not provide the service. is_available = 0 keeps the row and its
// price but hides the shop from that service filter in #4.

// $action is 'add', 'rate' or 'availability'. $rate is an exact decimal string.
function changeOffer(int $operatorId, string $action, int $serviceId, ?string $rate, ?int $available): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = lockVerifiedShop($operatorId)['shop_id'];

        $catalog = $db->prepare('SELECT service_name FROM service_type WHERE service_type_id = ?');
        $catalog->bind_param('i', $serviceId);
        $catalog->execute();
        if (!$catalog->get_result()->fetch_row()) {
            throw new InvalidArgumentException('Choose a service from the catalog.');
        }

        // The swap price is the dated global swap_rate. Its offer rate stays NULL.
        $isSwap = $serviceId === SERVICE_SWAP;
        if ($isSwap && $action === 'rate') {
            throw new InvalidArgumentException('The swap fee is set for the whole network. You can only change availability.');
        }
        if (!$isSwap && $action !== 'availability' && $rate === null) {
            throw new InvalidArgumentException('Enter a rate from 0.00 to 9999999999.99.');
        }

        if ($action === 'add') {
            $storedRate = $isSwap ? null : $rate;
            $insert = $db->prepare('INSERT INTO offers (shop_id, service_type_id, is_available, service_rate)
                                    VALUES (?, ?, 1, ?)');
            $insert->bind_param('iis', $shopId, $serviceId, $storedRate);
            try {
                $insert->execute();
            } catch (mysqli_sql_exception $error) {
                if ($error->getCode() === 1062) {
                    throw new InvalidArgumentException('Your shop already offers this service.');
                }
                throw $error;
            }
        } else {
            $existing = $db->prepare('SELECT is_available FROM offers
                                      WHERE shop_id = ? AND service_type_id = ? FOR UPDATE');
            $existing->bind_param('ii', $shopId, $serviceId);
            $existing->execute();
            if (!$existing->get_result()->fetch_row()) {
                throw new InvalidArgumentException('Add this service before changing it.');
            }
            if ($action === 'rate') {
                $update = $db->prepare('UPDATE offers SET service_rate = ? WHERE shop_id = ? AND service_type_id = ?');
                $update->bind_param('sii', $rate, $shopId, $serviceId);
            } elseif ($action === 'availability' && ($available === 0 || $available === 1)) {
                // Set the requested state rather than flipping it, so a repeated
                // request cannot undo the first one.
                $update = $db->prepare('UPDATE offers SET is_available = ? WHERE shop_id = ? AND service_type_id = ?');
                $update->bind_param('iii', $available, $shopId, $serviceId);
            } else {
                throw new InvalidArgumentException('Choose an action.');
            }
            $update->execute();
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
