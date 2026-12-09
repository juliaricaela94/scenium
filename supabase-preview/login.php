<?php
require __DIR__ . '/config.php';
if (($_SESSION['role'] ?? '') === 'Corporate Secretary') {
    preview_redirect('/secretary/dashboard.php');
}
$msg = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $now = time();
    if ($now - (int) ($_SESSION['attempt_window'] ?? 0) >= 60) {
        $_SESSION['attempt_window'] = $now;
        $_SESSION['attempts'] = 0;
    }
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        $msg = 'Please refresh the page and try again.';
    } elseif ((int) ($_SESSION['attempts'] ?? 0) >= 10) {
        $msg = 'Too many attempts. Wait one minute and try again.';
    } elseif ($email === '' || strlen($email) > 100 || $password === '' || strlen($password) > 4096) {
        $msg = 'Enter your Scenium email address and password.';
    } else {
        $_SESSION['attempts'] = (int) ($_SESSION['attempts'] ?? 0) + 1;
        try {
            $query = $db->prepare('SELECT user_id, fname, password, role, account_status FROM scenium."user" WHERE lower(email) = lower(?) LIMIT 1');
            $query->execute([$email]);
            $user = $query->fetch();
            if (!$user || !password_verify($password, (string) ($user['password'] ?? ''))) {
                $msg = 'Invalid email or password.';
            } elseif ($user['account_status'] === 'Pending') {
                $msg = 'Your account is still waiting for Owner approval.';
            } elseif ($user['account_status'] !== 'Active') {
                $msg = 'Your account cannot log in. Please contact Scenium.';
            } elseif ($user['role'] !== 'Corporate Secretary') {
                $msg = 'This preview is for the Corporate Secretary dashboard. Use your Secretary account.';
            } else {
                $_SESSION = [];
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['user_id'];
                $_SESSION['name'] = $user['fname'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                preview_redirect('/secretary/dashboard.php');
            }
        } catch (Throwable $error) {
            error_log('Scenium preview login failed; code=' . $error->getCode());
            $msg = 'Could not check your account. Please try again.';
        }
    }
    unset($password, $user);
}
?>
<section class="scenium-login-page">
    <header class="scenium-login-heading">
        <span class="owner-label">WELCOME TO SCENIUM</span>
        <h2>Log In</h2>
        <p>Sign in with your Corporate Secretary account.</p>
    </header>
    <?php if ($msg !== ''): ?>
        <div class="booking-message" role="alert"><?= e($msg) ?></div>
    <?php endif; ?>
    <form method="post" class="scenium-login-form">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <div class="booking-field">
            <label for="login-email">Email Address</label>
            <input id="login-email" name="email" type="email" maxlength="100" placeholder="Enter your email" autocomplete="username" value="<?= e($email) ?>" required>
        </div>
        <div class="booking-field">
            <label for="login-password">Password</label>
            <div class="password-field">
                <input id="login-password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>
                <button type="button" id="toggle-password" aria-controls="login-password" aria-label="Show password">Show</button>
            </div>
        </div>
        <button type="submit" class="scenium-login-submit">Log in</button>
    </form>
</section>
<script>
document.getElementById('toggle-password').addEventListener('click', function () {
    const input = document.getElementById('login-password');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    this.textContent = show ? 'Hide' : 'Show';
    this.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
});
</script>
