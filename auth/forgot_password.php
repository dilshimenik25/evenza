<?php
require __DIR__ . '/../includes/auth.php';
if (is_logged_in()) {
    redirect(home_for_role($_SESSION['user']['role']));
}

$error = '';
$success = false;
$siteOrigin = 'http://localhost:8080'; // change this when the site is put on a real server
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!csrf_ok()) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $user = db_row('SELECT id FROM users WHERE email = ?', [$email]);
        if ($user) {
            // Only a hash of the token is stored. reset_password.php accepts it for 30 minutes.
            $token = bin2hex(random_bytes(32));
            db_run('DELETE FROM password_resets WHERE user_id = ?', [(int) $user['id']]);
            db_run(
                'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))',
                [(int) $user['id'], hash('sha256', $token)],
            );
            $link = $siteOrigin . APP_URL . '/auth/reset_password.php?token=' . $token;
            $sent = @mail($email, 'Evenza password reset', "Use this link within 30 minutes:\n$link");
            // Local testing without a mail server: the link goes to the server's error log.
            if (!$sent && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
                error_log('Password reset link: ' . $link);
            }
        }
        $success = true; // same answer whether or not the account exists
    }
}
$pageTitle = 'Forgot password';
$layout = 'plain';
$bodyClass = 'auth-page';
require __DIR__ . '/../includes/header.php';
?>
<div class="box">
    <img src="assets/images/logo.png" class="logo-mark" alt="EvenzA">
    <h1 class="h4 fw-bold text-center mb-1">Forgot Password</h1>
    <p class="sub text-center mb-4">Enter your account email to get a reset link.</p>
    <?php if ($error): ?>
        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success py-2 small">
            If an account exists for that email, a reset link has been sent. It works for 30 minutes.
        </div>
        <a class="btn btn-evenza d-block text-center" href="auth/login.php">Go to Sign In</a>
    <?php else: ?>
        <form method="post" autocomplete="on">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="lbl mb-2" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" placeholder="Enter your email" value="<?= e($_POST['email'] ?? '') ?>" required autofocus autocomplete="email">
            </div>
            <button class="btn btn-evenza" type="submit">Send reset link</button>
        </form>
    <?php endif; ?>
    <?php if (!$success): ?>
        <div class="auth-divider" role="separator"><span>or</span></div>
        <a href="auth/login.php" class="btn-guest">Back to sign in</a>
        <p class="auth-foot mb-0" style="margin-top:14px">Remembered it? Go back and sign in.</p>
    <?php endif; ?>
</div>
<?php
$pageScripts = ['assets/js/auth.js'];
require __DIR__ . '/../includes/footer.php';
