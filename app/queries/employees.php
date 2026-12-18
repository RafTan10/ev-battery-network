<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/../operator-tools.php';

// #13 Employees are records under their supervising operator. They never get
// a user_account row. Every query is scoped by supervisor_id, which is the
// signed-in operator's user ID (not the shop ID).

function listEmployees(int $operatorId): array
{
    $stmt = db()->prepare('SELECT employee_id, employee_name, phone_number FROM employee
                           WHERE supervisor_id = ? ORDER BY employee_name, employee_id');
    $stmt->bind_param('i', $operatorId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function findEmployee(int $operatorId, int $employeeId): ?array
{
    $stmt = db()->prepare('SELECT employee_id, employee_name, phone_number FROM employee
                           WHERE employee_id = ? AND supervisor_id = ?');
    $stmt->bind_param('ii', $employeeId, $operatorId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function addEmployee(int $operatorId, int $employeeId, string $name, string $phone): void
{
    $db = db();
    $db->begin_transaction();
    try {
        lockVerifiedShop($operatorId);
        $stmt = $db->prepare('INSERT INTO employee (employee_id, supervisor_id, employee_name, phone_number)
                              VALUES (?, ?, ?, ?)');
        $stmt->bind_param('iiss', $employeeId, $operatorId, $name, $phone);
        $stmt->execute();
        $db->commit();
    } catch (mysqli_sql_exception $error) {
        $db->rollback();
        if ($error->getCode() === 1062) {
            // The ID is global, so it may belong to another shop. Do not say whose.
            throw new InvalidArgumentException("Employee ID $employeeId is already in use. Choose another ID.");
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

// The employee ID is the key and never changes. Only name and phone are editable.
function updateEmployee(int $operatorId, int $employeeId, string $name, string $phone): void
{
    $db = db();
    $db->begin_transaction();
    try {
        lockVerifiedShop($operatorId);
        $found = $db->prepare('SELECT employee_id FROM employee
                               WHERE employee_id = ? AND supervisor_id = ? FOR UPDATE');
        $found->bind_param('ii', $employeeId, $operatorId);
        $found->execute();
        if (!$found->get_result()->fetch_row()) {
            throw new InvalidArgumentException('That employee is not on your staff list.');
        }
        $stmt = $db->prepare('UPDATE employee SET employee_name = ?, phone_number = ?
                              WHERE employee_id = ? AND supervisor_id = ?');
        $stmt->bind_param('ssii', $name, $phone, $employeeId, $operatorId);
        $stmt->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function removeEmployee(int $operatorId, int $employeeId): void
{
    $db = db();
    $db->begin_transaction();
    try {
        lockVerifiedShop($operatorId);
        $stmt = $db->prepare('DELETE FROM employee WHERE employee_id = ? AND supervisor_id = ?');
        $stmt->bind_param('ii', $employeeId, $operatorId);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            throw new InvalidArgumentException('That employee is not on your staff list.');
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
