<?php
require __DIR__ . '/../includes/auth.php';
if (is_logged_in()) {
    redirect(home_for_role($_SESSION['user']['role']));
}

$token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
$error = '';
$success = false;
$valid = false;
if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $valid = (bool) db_row('SELECT id FROM password_resets WHERE token_hash = ? AND expires_at > NOW()', [
        hash('sha256', $token),
    ]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } elseif (!$valid) {
        $error = 'This reset link is invalid or has expired. Please request a new one.';
    } else {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (strlen($password) < 8) {
            $error = 'Please use at least 8 characters for your new password.';
        } elseif ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } else {
            $row = db_row('SELECT user_id FROM password_resets WHERE token_hash = ? AND expires_at > NOW()', [
                hash('sha256', $token),
            ]);
            if ($row) {
                db_run('UPDATE users SET password_hash = ? WHERE id = ?', [
                    password_hash($password, PASSWORD_DEFAULT),
                    (int) $row['user_id'],
                ]);
                db_run('DELETE FROM password_resets WHERE user_id = ?', [(int) $row['user_id']]);
                $success = true;
            } else {
                $error = 'This reset link is invalid or has expired. Please request a new one.';
            }
        }
    }
}
$pageTitle = 'Reset password';
$layout = 'plain';
$bodyClass = 'auth-page';
require __DIR__ . '/../includes/header.php';
?>
<div class="box">
    <img src="assets/images/logo.png" class="logo-mark" alt="EvenzA">
    <h1 class="h4 fw-bold text-center mb-1">Reset Password</h1>
    <p class="sub text-center mb-4">Choose a new password for your account.</p>
    <?php if ($success): ?>
        <div class="alert alert-success py-2 small">Your password has been reset successfully.</div>
        <a class="btn btn-evenza d-block text-center" href="auth/login.php">Go to Sign In</a>
    <?php elseif (!$valid): ?>
        <div class="alert alert-danger py-2 small">
            This reset link is invalid or has expired. Please request a new one.
        </div>
        <a class="btn btn-evenza d-block text-center" href="auth/forgot_password.php">Request New Link</a>
    <?php else: ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" autocomplete="new-password">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="mb-3">
                <label class="lbl mb-2" for="password">New Password</label>
                <div class="pw-wrap">
                    <input class="form-control" type="password" id="password" name="password" placeholder="Enter new password" minlength="8" required autocomplete="new-password">
                    <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="Show password" title="Show password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <div class="mb-4">
                <label class="lbl mb-2" for="confirm_password">Confirm New Password</label>
                <div class="pw-wrap">
                    <input class="form-control" type="password" id="confirm_password" name="confirm_password" placeholder="Confirm new password" minlength="8" required autocomplete="new-password">
                    <button type="button" class="pw-toggle" data-toggle-password="confirm_password" aria-label="Show password" title="Show password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <button class="btn btn-evenza" type="submit">Save New Password</button>
        </form>
    <?php endif; ?>
    <p class="text-center mt-4 mb-0"><a href="auth/login.php" class="auth-link">Back to sign in</a></p>
</div>
<?php
$pageScripts = ['assets/js/auth.js'];
require __DIR__ . '/../includes/footer.php';
