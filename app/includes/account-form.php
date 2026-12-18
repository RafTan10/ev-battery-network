<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../queries/auth.php';

if (isset($_SESSION['user_id'])) {
    redirectTo('/dashboard.php');
}
$pageTitle = $register ? 'Create customer account' : 'Log in';
$activePage = $register ? 'register' : 'login';
$phone = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $phone = preg_replace('/[\\s-]+/', '', postValue('phone_number'));
    $phone = preg_replace('/^\\+880/', '0', $phone);
    $password = postValue('password');
    if (!preg_match('/^01[0-9]{9}$/D', $phone)) {
        $error = 'Enter an 11-digit mobile number beginning with 01.';
    } elseif (strlen($password) > 72 || str_contains($password, "\0") || $password === '') {
        $error = 'Enter a valid password of up to 72 bytes.';
    } elseif ($register && (mb_strlen(trim($password), 'UTF-8') < 8 || $password !== postValue('password_confirm'))) {
        $error = 'Use at least 8 characters and make sure the passwords match.';
    } else {
        try {
            if ($register) {
                createCustomer($phone, $password);
                $_SESSION['registered'] = true;
                redirectTo('/login.php');
            }
            $user = findAccount($phone);
            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION = [
                    'user_id' => (int) $user['user_id'],
                    'role' => $user['role_name'],
                    'csrf_token' => bin2hex(random_bytes(32)),
                ];
                redirectTo('/');
            }
            $error = 'Incorrect phone number or password.';
        } catch (Throwable $exception) {
            $error = $exception->getCode() === 1062
                ? 'This phone number is already registered.'
                : 'Account service unavailable. Please try again.';
        }
    }
}
require __DIR__ . '/header.php';
?>
<main id="main" class="account-page">
    <section class="panel account-box">
        <h1><?= $pageTitle ?></h1>
        <p class="muted"><?= $register ? 'Register with your mobile number.' : 'Use your EV Battery Network account.' ?></p>
        <?php if (!empty($_SESSION['registered'])): unset($_SESSION['registered']); ?>
            <p class="success" role="status">Account created. You can now log in.</p>
        <?php endif; ?>
        <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <form method="post" class="stack">
            <?= csrfField() ?>
            <label>Phone number
                <input type="tel" name="phone_number" autocomplete="username" placeholder="01XXXXXXXXX" value="<?= h($phone) ?>" required>
            </label>
            <label>Password
                <input type="password" name="password" autocomplete="<?= $register ? 'new-password' : 'current-password' ?>" required>
            </label>
            <?php if ($register): ?>
                <small>Use at least 8 characters.</small>
                <label>Confirm password<input type="password" name="password_confirm" autocomplete="new-password" required></label>
            <?php endif; ?>
            <button type="submit" class="primary"><?= $register ? 'Create account' : 'Log in' ?></button>
        </form>
        <p class="switch"><?= $register ? 'Already registered? <a href="/login.php">Log in</a>' : 'New customer? <a href="/register.php">Register</a>' ?></p>
    </section>
</main>
<?php require __DIR__ . '/footer.php'; ?>
