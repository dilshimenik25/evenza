<?php
require __DIR__ . '/../includes/auth.php';
if (is_logged_in()) {
    redirect(home_for_role($_SESSION['user']['role']));
}

$error = '';
$success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Please use at least 8 characters for your new password.';
        } elseif ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } else {
            $user = db_row('SELECT id FROM users WHERE email = ?', [$email]);
            if (!$user) {
                $error = 'No account was found with that email address.';
            } else {
                db_run('UPDATE users SET password_hash = ? WHERE id = ?', [
                    password_hash($password, PASSWORD_DEFAULT),
                    (int) $user['id'],
                ]);
                // Invalidate any previously issued reset links for this account.
                try {
                    db_run('DELETE FROM password_resets WHERE user_id = ?', [(int) $user['id']]);
                } catch (Throwable $ignored) {
                }
                $success = true;
            }
        }
    }
}
$pageTitle = 'Change password';
$layout = 'plain';
$bodyClass = 'auth-page';
require __DIR__ . '/../includes/header.php';
?>
<div class="box">
    <img src="assets/images/logo.png" class="logo-mark" alt="EvenzA">
    <h1 class="h4 fw-bold text-center mb-1">Change Password</h1>
    <p class="sub text-center mb-4">Enter your account email and choose a new password.</p>
    <?php if ($error): ?>
        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success py-2 small">
            Your password has been changed successfully. You can now sign in with your new password.
        </div>
        <a class="btn btn-evenza d-block text-center" href="auth/login.php">Go to Sign In</a>
    <?php else: ?>
        <form method="post" autocomplete="on">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="lbl mb-2" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" placeholder="Enter your email" value="<?= e($_POST['email'] ?? '') ?>" required autofocus autocomplete="email">
            </div>
            <div class="mb-3">
                <label class="lbl mb-2" for="password">New Password</label>
                <div class="pw-wrap">
                    <input class="form-control" type="password" id="password" name="password" placeholder="Enter new password" minlength="8" required autocomplete="new-password">
                    <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="Show password" title="Show password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <small class="text-muted"></small>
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
    <?php if (!$success): ?>
        <div class="auth-divider" role="separator"><span>or</span></div>
        <a href="auth/login.php" class="btn-guest">Back to sign in</a>
        <p class="auth-foot mb-0" style="margin-top:14px">Changed your mind? You can keep your current password.</p>
    <?php endif; ?>
</div>
<?php
$pageScripts = ['assets/js/auth.js'];
require __DIR__ . '/../includes/footer.php';
