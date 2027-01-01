<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/shop-details.php';
require_once __DIR__ . '/../operator-tools.php';

// #19 A walk-in repair is bike + activity + service_job. The bike is found by
// its unique plate or created without an owner. The activity has no customer
// and is handled by the signed-in operator's shop. The job shares the
// activity's ID. Every later change checks ownership through that activity.

// Bike models this shop may service: an official shop only its own brand,
// a local shop every brand. The same rule is checked again on every write.
function serviceableBikeModels(int $shopId): array
{
    $stmt = db()->prepare("SELECT m.bike_model_id, m.model_name, b.brand_name
                           FROM shop s
                           JOIN bike_model m ON s.shop_type = 'Local'
                                OR (s.shop_type = 'Official' AND m.brand_id = s.represented_brand_id)
                           JOIN brand b ON b.brand_id = m.brand_id
                           WHERE s.shop_id = ?
                           ORDER BY b.brand_name, m.model_name");
    $stmt->bind_param('i', $shopId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function openRepair(int $operatorId, string $plate, int $bikeModelId, string $problem,
                    ?string $notes, ?string $cost, DateTimeImmutable $now): int
{
    $db = db();
    $db->begin_transaction();
    try {
        $shop = lockVerifiedShop($operatorId);
        $shopId = $shop['shop_id'];

        $offer = $db->prepare('SELECT is_available FROM offers
                               WHERE shop_id = ? AND service_type_id = ? FOR UPDATE');
        $service = SERVICE_REPAIR;
        $offer->bind_param('ii', $shopId, $service);
        $offer->execute();
        $row = $offer->get_result()->fetch_assoc();
        if (!$row || !$row['is_available']) {
            throw new InvalidArgumentException('Servicing and repair is not available at your shop. Turn it on under Services first.');
        }

        $modelQuery = $db->prepare('SELECT m.brand_id, m.model_name, b.brand_name FROM bike_model m
                                    JOIN brand b ON b.brand_id = m.brand_id WHERE m.bike_model_id = ?');
        $modelQuery->bind_param('i', $bikeModelId);
        $modelQuery->execute();
        $model = $modelQuery->get_result()->fetch_assoc();
        if (!$model) {
            throw new InvalidArgumentException('Choose a bike model from the list.');
        }
        if ($shop['shop_type'] === 'Official' && (int) $model['brand_id'] !== (int) $shop['represented_brand_id']) {
            throw new InvalidArgumentException('Official shops can only service bikes of their own brand. '
                . $model['brand_name'] . ' ' . $model['model_name'] . ' is not eligible.');
        }

        // Reuse the bike with this plate, but never change its model or owner.
        $bikeQuery = $db->prepare('SELECT b.bike_id, b.bike_model_id, m.model_name FROM bike b
                                   JOIN bike_model m ON m.bike_model_id = b.bike_model_id
                                   WHERE b.plate_number = ? FOR UPDATE');
        $bikeQuery->bind_param('s', $plate);
        $bikeQuery->execute();
        $bike = $bikeQuery->get_result()->fetch_assoc();
        if ($bike && (int) $bike['bike_model_id'] !== $bikeModelId) {
            throw new InvalidArgumentException("Plate $plate is already recorded as a " . $bike['model_name']
                . '. Check the plate or choose that model.');
        }
        if ($bike) {
            $bikeId = (int) $bike['bike_id'];
            $openJob = $db->prepare("SELECT j.activity_id FROM service_job j
                                     JOIN activity a ON a.activity_id = j.activity_id
                                     WHERE j.bike_id = ? AND a.handling_shop_id = ? AND j.job_status = 'open'
                                     FOR UPDATE");
            $openJob->bind_param('ii', $bikeId, $shopId);
            $openJob->execute();
            if ($openJob->get_result()->fetch_row()) {
                throw new InvalidArgumentException("$plate already has an open job here. Update that job instead.");
            }
        } else {
            $newBike = $db->prepare('INSERT INTO bike (bike_model_id, owner_customer_id, plate_number) VALUES (?, NULL, ?)');
            $newBike->bind_param('is', $bikeModelId, $plate);
            $newBike->execute();
            $bikeId = $db->insert_id;
        }

        $createdAt = sqlTime($now);
        $activity = $db->prepare('INSERT INTO activity (created_at, customer_id, handling_shop_id) VALUES (?, NULL, ?)');
        $activity->bind_param('si', $createdAt, $shopId);
        $activity->execute();
        $activityId = $db->insert_id;

        $job = $db->prepare("INSERT INTO service_job (activity_id, bike_id, service_type_id, appointment_at,
                                 problem_description, work_notes, job_status, cost)
                             VALUES (?, ?, ?, NULL, ?, ?, 'open', ?)");
        $job->bind_param('iiisss', $activityId, $bikeId, $service, $problem, $notes, $cost);
        $job->execute();
        $db->commit();
        return $activityId;
    } catch (mysqli_sql_exception $error) {
        $db->rollback();
        if ($error->getCode() === 1062) {
            // Another request created a bike with this plate at the same moment.
            throw new InvalidArgumentException('That plate was just recorded by another request. Submit the form again.');
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Update notes and cost of an open job, or complete it. $complete requires a cost.
function updateRepair(int $operatorId, int $activityId, ?string $notes, ?string $cost, bool $complete): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $shopId = lockVerifiedShop($operatorId)['shop_id'];
        $find = $db->prepare('SELECT j.job_status FROM service_job j
                              JOIN activity a ON a.activity_id = j.activity_id
                              WHERE j.activity_id = ? AND a.handling_shop_id = ? FOR UPDATE');
        $find->bind_param('ii', $activityId, $shopId);
        $find->execute();
        $job = $find->get_result()->fetch_assoc();
        if (!$job) {
            throw new InvalidArgumentException('That job does not belong to your shop.');
        }
        if ($job['job_status'] !== 'open') {
            throw new InvalidArgumentException('Only open jobs can be changed. This job is ' . $job['job_status'] . '.');
        }
        if ($complete && $cost === null) {
            throw new InvalidArgumentException('Enter the final cost before completing the job.');
        }

        $status = $complete ? 'completed' : 'open';
        $update = $db->prepare("UPDATE service_job SET work_notes = ?, cost = ?, job_status = ?
                                WHERE activity_id = ? AND job_status = 'open'");
        $update->bind_param('sssi', $notes, $cost, $status, $activityId);
        $update->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// Current work first (open, then booked), then the most recent finished jobs.
// Booked rows are #10 customer bookings, soonest appointment first.
function shopJobs(int $shopId, bool $finished, int $limit = 30): array
{
    $statuses = $finished ? "'completed', 'cancelled'" : "'open', 'booked'";
    $stmt = db()->prepare("SELECT j.activity_id, j.job_status, j.problem_description, j.work_notes, j.cost,
                                  j.appointment_at, a.created_at, a.customer_id, u.phone_number AS customer_phone,
                                  b.plate_number, m.model_name, br.brand_name
                           FROM service_job j
                           JOIN activity a ON a.activity_id = j.activity_id
                           JOIN bike b ON b.bike_id = j.bike_id
                           JOIN bike_model m ON m.bike_model_id = b.bike_model_id
                           JOIN brand br ON br.brand_id = m.brand_id
                           LEFT JOIN user_account u ON u.user_id = a.customer_id
                           WHERE a.handling_shop_id = ? AND j.job_status IN ($statuses)
                           ORDER BY j.job_status = 'booked', CASE WHEN j.job_status = 'booked' THEN j.appointment_at END,
                                    a.created_at DESC, j.activity_id DESC
                           LIMIT ?");
    $stmt->bind_param('ii', $shopId, $limit);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
