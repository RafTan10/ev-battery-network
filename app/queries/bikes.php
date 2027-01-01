<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

// #2 A customer's bikes. The plate is unique across the network. A plate a
// shop recorded during a walk-in repair (#19) has no owner and can be claimed
// once, if the model matches. A plate owned by another customer is refused.

function customerBikes(int $customerId): array
{
    $stmt = db()->prepare('SELECT k.bike_id, k.plate_number, m.bike_model_id, m.model_name, b.brand_name,
                                  (SELECT COUNT(*) FROM fits f WHERE f.bike_model_id = m.bike_model_id) AS batteries
                           FROM bike k
                           JOIN bike_model m ON m.bike_model_id = k.bike_model_id
                           JOIN brand b ON b.brand_id = m.brand_id
                           WHERE k.owner_customer_id = ?
                           ORDER BY k.plate_number');
    $stmt->bind_param('i', $customerId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// The battery models that fit each of the customer's bikes, through fits.
function batteriesForCustomerBikes(int $customerId): array
{
    $stmt = db()->prepare("SELECT k.bike_id, bat.battery_model_id, bat.model_number, bat.voltage_v, bat.capacity_ah,
                                  bat.origin_label, COALESCE(br.brand_name, 'Local') AS brand_name
                           FROM bike k
                           JOIN fits f ON f.bike_model_id = k.bike_model_id
                           JOIN battery_model bat ON bat.battery_model_id = f.battery_model_id
                           LEFT JOIN brand br ON br.brand_id = bat.brand_id
                           WHERE k.owner_customer_id = ?
                           ORDER BY bat.origin_label DESC, bat.model_number");
    $stmt->bind_param('i', $customerId);
    $stmt->execute();
    $byBike = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $byBike[$row['bike_id']][] = $row;
    }
    return $byBike;
}

function bikeModelChoices(): array
{
    return db()->query('SELECT m.bike_model_id, m.model_name, b.brand_name
                        FROM bike_model m JOIN brand b ON b.brand_id = m.brand_id
                        ORDER BY b.brand_name, m.model_name')->fetch_all(MYSQLI_ASSOC);
}

// Returns 'added' or 'claimed'.
function addCustomerBike(int $customerId, int $bikeModelId, string $plate): string
{
    $db = db();
    $db->begin_transaction();
    try {
        $model = $db->prepare('SELECT bike_model_id FROM bike_model WHERE bike_model_id = ?');
        $model->bind_param('i', $bikeModelId);
        $model->execute();
        if (!$model->get_result()->fetch_row()) {
            throw new InvalidArgumentException('Choose a bike model from the list.');
        }

        // Lock the plate's row, if any, so two customers cannot claim it at once.
        $find = $db->prepare('SELECT bike_id, bike_model_id, owner_customer_id FROM bike WHERE plate_number = ? FOR UPDATE');
        $find->bind_param('s', $plate);
        $find->execute();
        $bike = $find->get_result()->fetch_assoc();

        if (!$bike) {
            $insert = $db->prepare('INSERT INTO bike (bike_model_id, owner_customer_id, plate_number) VALUES (?, ?, ?)');
            $insert->bind_param('iis', $bikeModelId, $customerId, $plate);
            $insert->execute();
            $result = 'added';
        } elseif ((int) $bike['owner_customer_id'] === $customerId) {
            throw new InvalidArgumentException("$plate is already on your list.");
        } elseif ($bike['owner_customer_id'] !== null) {
            // Do not reveal who owns it.
            throw new InvalidArgumentException("$plate is registered to another account. Contact a shop if this is your bike.");
        } elseif ((int) $bike['bike_model_id'] !== $bikeModelId) {
            throw new InvalidArgumentException("A shop has recorded $plate as a different model. Check the model or ask the shop to correct it.");
        } else {
            $claim = $db->prepare('UPDATE bike SET owner_customer_id = ? WHERE bike_id = ? AND owner_customer_id IS NULL');
            $claim->bind_param('ii', $customerId, $bike['bike_id']);
            $claim->execute();
            $result = 'claimed';
        }
        $db->commit();
        return $result;
    } catch (mysqli_sql_exception $error) {
        $db->rollback();
        if ($error->getCode() === 1062) {
            throw new InvalidArgumentException('That plate was just registered by another request. Try again.');
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// A bike with no history is deleted, so a typing mistake can be fixed by
// adding it again. A bike that shops have worked on keeps its record and its
// history; only the link to this customer is removed.
// Returns [plate, 'deleted' or 'released'].
function removeCustomerBike(int $customerId, int $bikeId): array
{
    $db = db();
    $db->begin_transaction();
    try {
        $find = $db->prepare('SELECT plate_number FROM bike WHERE bike_id = ? AND owner_customer_id = ? FOR UPDATE');
        $find->bind_param('ii', $bikeId, $customerId);
        $find->execute();
        $bike = $find->get_result()->fetch_assoc();
        if (!$bike) {
            throw new InvalidArgumentException('That bike is not on your list.');
        }
        try {
            $db->query('SAVEPOINT try_delete');
            $delete = $db->prepare('DELETE FROM bike WHERE bike_id = ?');
            $delete->bind_param('i', $bikeId);
            $delete->execute();
            $result = 'deleted';
        } catch (mysqli_sql_exception $error) {
            // 1451 or 1217: a service job, order or request still uses this bike.
            if (!in_array($error->getCode(), [1451, 1217], true)) throw $error;
            $db->query('ROLLBACK TO SAVEPOINT try_delete');
            $release = $db->prepare('UPDATE bike SET owner_customer_id = NULL WHERE bike_id = ? AND owner_customer_id = ?');
            $release->bind_param('ii', $bikeId, $customerId);
            $release->execute();
            $result = 'released';
        }
        $db->commit();
        return [$bike['plate_number'], $result];
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
