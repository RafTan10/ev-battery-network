<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

// #24 Admin catalog: brands, bike models, official battery models and the
// fits relation (which battery fits which bike model). Deleting is allowed
// only when nothing else uses the row. Foreign keys enforce that: MySQL
// refuses the DELETE with error 1451 (or 1217, depending on the account's
// privileges), and the page explains it.

const FK_IN_USE = [1451, 1217];
const DUPLICATE = 1062;

function catalogBrands(): array
{
    return db()->query('SELECT b.brand_id, b.brand_name,
                               (SELECT COUNT(*) FROM bike_model m WHERE m.brand_id = b.brand_id) AS bike_models,
                               (SELECT COUNT(*) FROM battery_model m WHERE m.brand_id = b.brand_id) AS battery_models,
                               (SELECT COUNT(*) FROM shop s WHERE s.represented_brand_id = b.brand_id) AS shops
                        FROM brand b ORDER BY b.brand_name')->fetch_all(MYSQLI_ASSOC);
}

function catalogBikeModels(): array
{
    return db()->query('SELECT m.bike_model_id, m.model_name, m.brand_id, b.brand_name,
                               (SELECT COUNT(*) FROM bike k WHERE k.bike_model_id = m.bike_model_id) AS bikes,
                               (SELECT COUNT(*) FROM fits f WHERE f.bike_model_id = m.bike_model_id) AS batteries
                        FROM bike_model m JOIN brand b ON b.brand_id = m.brand_id
                        ORDER BY b.brand_name, m.model_name')->fetch_all(MYSQLI_ASSOC);
}

// Every battery model, official and local, with how many bike models it fits.
function catalogBatteries(): array
{
    return db()->query('SELECT m.battery_model_id, m.model_number, m.voltage_v, m.capacity_ah, m.chemistry,
                               m.list_price, m.warranty_months, m.brand_id, m.origin_label,
                               b.brand_name, s.shop_name AS origin_shop,
                               (SELECT COUNT(*) FROM fits f WHERE f.battery_model_id = m.battery_model_id) AS fits
                        FROM battery_model m
                        LEFT JOIN brand b ON b.brand_id = m.brand_id
                        LEFT JOIN shop s ON s.shop_id = m.origin_local_shop_id
                        ORDER BY m.origin_label DESC, b.brand_name, m.model_number')->fetch_all(MYSQLI_ASSOC);
}

function catalogBattery(int $batteryId): ?array
{
    $stmt = db()->prepare('SELECT m.*, b.brand_name FROM battery_model m
                           LEFT JOIN brand b ON b.brand_id = m.brand_id WHERE m.battery_model_id = ?');
    $stmt->bind_param('i', $batteryId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Bike models a battery may fit: its own brand's models for an official
// battery, every model for a local one. `fitted` marks the current fits.
function fitChoices(int $batteryId): array
{
    $stmt = db()->prepare('SELECT m.bike_model_id, m.model_name, b.brand_name,
                                  (f.battery_model_id IS NOT NULL) AS fitted
                           FROM battery_model bat
                           JOIN bike_model m ON bat.brand_id IS NULL OR m.brand_id = bat.brand_id
                           JOIN brand b ON b.brand_id = m.brand_id
                           LEFT JOIN fits f ON f.bike_model_id = m.bike_model_id AND f.battery_model_id = bat.battery_model_id
                           WHERE bat.battery_model_id = ?
                           ORDER BY b.brand_name, m.model_name');
    $stmt->bind_param('i', $batteryId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Run one write and turn the expected MySQL errors into messages.
function catalogWrite(callable $work, string $duplicateMessage = 'That name is already in use.')
{
    $db = db();
    $db->begin_transaction();
    try {
        $result = $work($db);
        $db->commit();
        return $result;
    } catch (mysqli_sql_exception $error) {
        $db->rollback();
        if ($error->getCode() === DUPLICATE) {
            throw new InvalidArgumentException($duplicateMessage);
        }
        if (in_array($error->getCode(), FK_IN_USE, true)) {
            throw new InvalidArgumentException('This entry is still in use, so it cannot be deleted. Remove what uses it first.');
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Shared check: exactly one row changed, otherwise the target was not found.
function requireOneRow(mysqli_stmt $stmt, string $what): void
{
    $stmt->execute();
    if ($stmt->affected_rows < 1) {
        throw new InvalidArgumentException("That $what no longer exists.");
    }
}

function saveBrand(?int $brandId, string $name): void
{
    catalogWrite(function (mysqli $db) use ($brandId, $name) {
        if ($brandId === null) {
            $stmt = $db->prepare('INSERT INTO brand (brand_name) VALUES (?)');
            $stmt->bind_param('s', $name);
            $stmt->execute();
        } else {
            $find = $db->prepare('SELECT brand_id FROM brand WHERE brand_id = ? FOR UPDATE');
            $find->bind_param('i', $brandId);
            $find->execute();
            if (!$find->get_result()->fetch_row()) throw new InvalidArgumentException('That brand no longer exists.');
            $stmt = $db->prepare('UPDATE brand SET brand_name = ? WHERE brand_id = ?');
            $stmt->bind_param('si', $name, $brandId);
            $stmt->execute();
        }
    }, "A brand called $name already exists.");
}

function deleteBrand(int $brandId): void
{
    catalogWrite(function (mysqli $db) use ($brandId) {
        $stmt = $db->prepare('DELETE FROM brand WHERE brand_id = ?');
        $stmt->bind_param('i', $brandId);
        requireOneRow($stmt, 'brand');
    });
}

// A bike model keeps its brand; only the name can change after it is added.
function saveBikeModel(?int $bikeModelId, ?int $brandId, string $name): void
{
    catalogWrite(function (mysqli $db) use ($bikeModelId, $brandId, $name) {
        if ($bikeModelId === null) {
            $stmt = $db->prepare('INSERT INTO bike_model (brand_id, model_name) SELECT brand_id, ? FROM brand WHERE brand_id = ?');
            $stmt->bind_param('si', $name, $brandId);
            requireOneRow($stmt, 'brand');
        } else {
            $find = $db->prepare('SELECT bike_model_id FROM bike_model WHERE bike_model_id = ? FOR UPDATE');
            $find->bind_param('i', $bikeModelId);
            $find->execute();
            if (!$find->get_result()->fetch_row()) throw new InvalidArgumentException('That bike model no longer exists.');
            $stmt = $db->prepare('UPDATE bike_model SET model_name = ? WHERE bike_model_id = ?');
            $stmt->bind_param('si', $name, $bikeModelId);
            $stmt->execute();
        }
    }, "That brand already has a bike model called $name.");
}

// Fits rows belong to the catalog, so they go with the model. Bikes,
// emergency requests or anything else still using it block the delete.
function deleteBikeModel(int $bikeModelId): void
{
    catalogWrite(function (mysqli $db) use ($bikeModelId) {
        $fits = $db->prepare('DELETE FROM fits WHERE bike_model_id = ?');
        $fits->bind_param('i', $bikeModelId);
        $fits->execute();
        $stmt = $db->prepare('DELETE FROM bike_model WHERE bike_model_id = ?');
        $stmt->bind_param('i', $bikeModelId);
        requireOneRow($stmt, 'bike model');
    });
}

// $spec holds validated strings plus int warranty_months. Official batteries
// only: local models are created by local shops (#16).
function addOfficialBattery(int $brandId, array $spec): int
{
    return catalogWrite(function (mysqli $db) use ($brandId, $spec) {
        $brand = $db->prepare('SELECT brand_id FROM brand WHERE brand_id = ?');
        $brand->bind_param('i', $brandId);
        $brand->execute();
        if (!$brand->get_result()->fetch_row()) throw new InvalidArgumentException('Choose a brand.');
        $same = $db->prepare('SELECT 1 FROM battery_model WHERE brand_id = ? AND model_number = ?');
        $same->bind_param('is', $brandId, $spec['model_number']);
        $same->execute();
        if ($same->get_result()->fetch_row()) {
            throw new InvalidArgumentException('That brand already has a battery called ' . $spec['model_number'] . '.');
        }
        $stmt = $db->prepare('INSERT INTO battery_model (model_number, voltage_v, capacity_ah, chemistry, list_price,
                                                         warranty_months, brand_id, origin_local_shop_id)
                              VALUES (?, ?, ?, ?, ?, ?, ?, NULL)');
        $stmt->bind_param('sssssii', $spec['model_number'], $spec['voltage_v'], $spec['capacity_ah'],
                          $spec['chemistry'], $spec['list_price'], $spec['warranty_months'], $brandId);
        $stmt->execute();
        return $db->insert_id;
    });
}

// Specs and price can change; brand and origin cannot. Orders keep their
// own copy of price and warranty in order_item, so past sales are unaffected.
function updateOfficialBattery(int $batteryId, array $spec): void
{
    catalogWrite(function (mysqli $db) use ($batteryId, $spec) {
        $find = $db->prepare('SELECT brand_id FROM battery_model WHERE battery_model_id = ? FOR UPDATE');
        $find->bind_param('i', $batteryId);
        $find->execute();
        $row = $find->get_result()->fetch_assoc();
        if (!$row) throw new InvalidArgumentException('That battery no longer exists.');
        if ($row['brand_id'] === null) throw new InvalidArgumentException('Local models are edited by the shop that created them.');
        $brandId = (int) $row['brand_id'];
        $same = $db->prepare('SELECT 1 FROM battery_model WHERE brand_id = ? AND model_number = ? AND battery_model_id <> ?');
        $same->bind_param('isi', $brandId, $spec['model_number'], $batteryId);
        $same->execute();
        if ($same->get_result()->fetch_row()) {
            throw new InvalidArgumentException('That brand already has a battery called ' . $spec['model_number'] . '.');
        }
        $stmt = $db->prepare('UPDATE battery_model SET model_number = ?, voltage_v = ?, capacity_ah = ?, chemistry = ?,
                                     list_price = ?, warranty_months = ? WHERE battery_model_id = ?');
        $stmt->bind_param('sssssii', $spec['model_number'], $spec['voltage_v'], $spec['capacity_ah'],
                          $spec['chemistry'], $spec['list_price'], $spec['warranty_months'], $batteryId);
        $stmt->execute();
    });
}

function deleteBattery(int $batteryId): void
{
    catalogWrite(function (mysqli $db) use ($batteryId) {
        $fits = $db->prepare('DELETE FROM fits WHERE battery_model_id = ?');
        $fits->bind_param('i', $batteryId);
        $fits->execute();
        $stmt = $db->prepare('DELETE FROM battery_model WHERE battery_model_id = ?');
        $stmt->bind_param('i', $batteryId);
        requireOneRow($stmt, 'battery');
    });
}

// Replace the fit list of one battery. Every chosen bike model must be
// eligible: same brand for an official battery, any brand for a local one.
function saveFits(int $batteryId, array $bikeModelIds): int
{
    return catalogWrite(function (mysqli $db) use ($batteryId, $bikeModelIds) {
        $find = $db->prepare('SELECT brand_id FROM battery_model WHERE battery_model_id = ? FOR UPDATE');
        $find->bind_param('i', $batteryId);
        $find->execute();
        $battery = $find->get_result()->fetch_assoc();
        if (!$battery) throw new InvalidArgumentException('That battery no longer exists.');

        $check = $db->prepare('SELECT brand_id FROM bike_model WHERE bike_model_id = ?');
        foreach ($bikeModelIds as $bikeModelId) {
            $check->bind_param('i', $bikeModelId);
            $check->execute();
            $bike = $check->get_result()->fetch_assoc();
            if (!$bike) throw new InvalidArgumentException('One of the chosen bike models no longer exists.');
            if ($battery['brand_id'] !== null && (int) $bike['brand_id'] !== (int) $battery['brand_id']) {
                throw new InvalidArgumentException('An official battery can only fit bike models of its own brand.');
            }
        }

        $clear = $db->prepare('DELETE FROM fits WHERE battery_model_id = ?');
        $clear->bind_param('i', $batteryId);
        $clear->execute();
        $insert = $db->prepare('INSERT INTO fits (bike_model_id, battery_model_id) VALUES (?, ?)');
        foreach ($bikeModelIds as $bikeModelId) {
            $insert->bind_param('ii', $bikeModelId, $batteryId);
            $insert->execute();
        }
        return count($bikeModelIds);
    });
}
