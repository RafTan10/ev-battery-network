<?php
require_once __DIR__ . '/../app/auth.php';
$operatorId = requireLogin('shop_operator');
require_once __DIR__ . '/../app/queries/employees.php';

// Read and check the posted employee fields. Phone numbers stay strings.
function employeeInput(): array
{
    $name = trim(preg_replace('/\s+/u', ' ', postValue('employee_name')));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
        throw new InvalidArgumentException('Enter a name of up to 150 characters.');
    }
    $phone = normalizePhone(postValue('phone_number'));
    if ($phone === null) {
        throw new InvalidArgumentException('Enter an 11-digit mobile number beginning with 01 or +8801.');
    }
    $id = positiveId(trim(postValue('employee_id')));
    if ($id === null) {
        throw new InvalidArgumentException('Enter a whole-number employee ID from 1 to ' . MAX_UNSIGNED_INT . '.');
    }
    return [$id, $name, $phone];
}

$error = '';
$form = ['mode' => 'add', 'employee_id' => '', 'employee_name' => '', 'phone_number' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    startOperatorPost('/employees.php');
    $action = postValue('action');
    $form = ['mode' => $action === 'update' ? 'edit' : 'add', 'employee_id' => postValue('employee_id'),
             'employee_name' => postValue('employee_name'), 'phone_number' => postValue('phone_number')];
    try {
        if ($action === 'add') {
            [$id, $name, $phone] = employeeInput();
            addEmployee($operatorId, $id, $name, $phone);
            flash('success', "Employee $id added.");
        } elseif ($action === 'update') {
            [$id, $name, $phone] = employeeInput();
            updateEmployee($operatorId, $id, $name, $phone);
            flash('success', "Employee $id updated.");
        } elseif ($action === 'remove') {
            $id = positiveId(postValue('employee_id'));
            if ($id === null) {
                throw new InvalidArgumentException('That employee is not on your staff list.');
            }
            removeEmployee($operatorId, $id);
            flash('success', "Employee $id removed.");
        } else {
            throw new InvalidArgumentException('Choose an action.');
        }
        redirectTo('/employees.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        if ($action === 'remove') $form['mode'] = 'add';
    } catch (Throwable $exception) {
        error_log('Employee change failed with code ' . $exception->getCode());
        $error = 'The employee could not be saved. Please try again.';
    }
}

try {
    $shop = operatorShop($operatorId);
    $employees = $shop['verification_status'] === 'verified' ? listEmployees($operatorId) : [];
    $confirm = null;
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $shop['verification_status'] === 'verified') {
        foreach (['edit', 'remove'] as $mode) {
            if (!isset($_GET[$mode])) continue;
            $id = positiveId($_GET[$mode]);
            $found = $id === null ? null : findEmployee($operatorId, $id);
            if (!$found) {
                http_response_code(404);
                $error = 'That employee is not on your staff list.';
            } elseif ($mode === 'edit') {
                $form = ['mode' => 'edit'] + $found;
            } else {
                $confirm = $found;
            }
        }
    }
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Employees could not be loaded. Please try again.');
}

$pageTitle = 'Employees';
$activePage = 'operator';
$pageStyles = ['/assets/css/operator-services.css'];
require __DIR__ . '/../app/includes/header.php';
?>
<main id="main" class="workspace ops">
    <a href="/dashboard.php">← Dashboard</a>
    <h1>Employees</h1>
    <p class="muted"><?= h($shop['shop_name']) ?> · Staff records only. Employees do not get logins.</p>
    <?php if ($message = flash('success')): ?><p class="success" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($message = flash('notice')): ?><p class="notice" role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <?php if ($shop['verification_status'] !== 'verified'): ?>
        <?= pendingShopPanel() ?>
    <?php else: ?>
        <?php if ($confirm): ?>
            <section class="panel confirm" aria-labelledby="confirm-title">
                <h2 id="confirm-title">Remove <?= h($confirm['employee_name']) ?>?</h2>
                <p>Employee ID <?= (int) $confirm['employee_id'] ?> will be deleted from your staff list. This cannot be undone.</p>
                <form method="post" class="button-row">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="employee_id" value="<?= (int) $confirm['employee_id'] ?>">
                    <button class="danger" type="submit">Remove employee</button>
                    <a href="/employees.php">Cancel</a>
                </form>
            </section>
        <?php else: ?>
            <section class="panel" aria-labelledby="form-title">
                <h2 id="form-title"><?= $form['mode'] === 'edit' ? 'Edit employee' : 'Add an employee' ?></h2>
                <form method="post" class="field-row employee-form">
                    <?= csrfField() ?><?= formOnceField() ?>
                    <input type="hidden" name="action" value="<?= $form['mode'] === 'edit' ? 'update' : 'add' ?>">
                    <?php if ($form['mode'] === 'edit'): ?>
                        <input type="hidden" name="employee_id" value="<?= h($form['employee_id']) ?>">
                        <div class="fixed-id"><span>Employee ID</span><strong><?= h($form['employee_id']) ?></strong></div>
                    <?php else: ?>
                        <label>Employee ID<input name="employee_id" inputmode="numeric" pattern="[1-9][0-9]{0,9}" maxlength="10" value="<?= h($form['employee_id']) ?>" required></label>
                    <?php endif; ?>
                    <label>Name<input name="employee_name" maxlength="150" value="<?= h($form['employee_name']) ?>" required></label>
                    <label>Mobile number<input name="phone_number" type="tel" placeholder="01XXXXXXXXX" value="<?= h($form['phone_number']) ?>" required></label>
                    <div class="button-row">
                        <button class="primary" type="submit"><?= $form['mode'] === 'edit' ? 'Save changes' : 'Add employee' ?></button>
                        <?php if ($form['mode'] === 'edit'): ?><a href="/employees.php">Cancel</a><?php endif; ?>
                    </div>
                </form>
                <?php if ($form['mode'] !== 'edit'): ?>
                    <p>Employee IDs are unique across the network and cannot be changed later.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="panel" aria-labelledby="staff-title">
            <h2 id="staff-title">Staff list</h2>
            <?php if (!$employees): ?>
                <p>No employees yet.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead><tr><th scope="col">ID</th><th scope="col">Name</th><th scope="col">Mobile</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                            <?php foreach ($employees as $employee): ?>
                                <tr>
                                    <td><?= (int) $employee['employee_id'] ?></td>
                                    <th scope="row"><?= h($employee['employee_name']) ?></th>
                                    <td><?= h($employee['phone_number']) ?></td>
                                    <td class="actions">
                                        <a href="/employees.php?edit=<?= (int) $employee['employee_id'] ?>" aria-label="Edit <?= h($employee['employee_name']) ?>">Edit</a>
                                        <a href="/employees.php?remove=<?= (int) $employee['employee_id'] ?>" aria-label="Remove <?= h($employee['employee_name']) ?>">Remove</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<script src="/assets/js/operator-forms.js"></script>
<?php require __DIR__ . '/../app/includes/footer.php'; ?>
