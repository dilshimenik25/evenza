<?php
require __DIR__ . '/includes/auth.php';

$next = safe_next($_GET['next'] ?? '');
if (is_logged_in()) redirect(($next && $_SESSION['user']['role'] === 'Participant') ? $next : home_for_role($_SESSION['user']['role']));

// A real bcrypt hash of a random string. Used so the login takes the same time
// whether or not the email exists.
const DUMMY_HASH = '$2y$10$y2Edq1UDhuI8lfWxPdTSYeIk8gVLP6nD/kHy3jGVsyPBTaOmHLnWC';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = strtolower(trim($_POST['email'] ?? ''));
  $pass  = $_POST['password'] ?? '';

  // Simple brute-force slow-down: max 5 tries per 10 minutes per session.
  $_SESSION['tries'] = array_filter($_SESSION['tries'] ?? [], fn($t) => $t > time() - 600);

  if (!csrf_ok()) {
    $error = 'Session expired. Please try again.';
  } elseif (count($_SESSION['tries']) >= 5) {
    $error = 'Too many attempts. Please wait a few minutes.';
  } else {
    // DB QUERY: find the account by email
    $u  = db_row('SELECT id, full_name, email, password_hash, role FROM users WHERE email = ?', [$email]);
    $ok = password_verify($pass, $u['password_hash'] ?? DUMMY_HASH) && $u;
    if ($ok) {
      sign_in($u);
      unset($_SESSION['tries']);
      // Clear any previously remembered email so the sign-in form opens blank.
      $opts = ['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])];
      setcookie('ev_email', '', $opts + ['expires' => time() - 3600]);
      redirect(($next && $u['role'] === 'Participant') ? $next : home_for_role($u['role']));
    }
    $_SESSION['tries'][] = time();
    $error = 'Incorrect email or password.';
  }
}
$prefill = '';
$remembered = false;
render_head('Sign in');
?>
<body class="auth-page">
<main class="box">
  <div class="logo-icon lg"><?= logo_svg() ?></div>
  <h1 class="h4 fw-bold text-center mb-1">Welcome to EvenzA</h1>
  <p class="sub text-center mb-4">Sign in to manage or join events</p>

  <?= flash_render() ?>
  <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="mb-3">
      <label class="lbl mb-2" for="email">Email</label>
      <input class="form-control" type="email" id="email" name="email" placeholder="Enter your email" required autocomplete="off" autocapitalize="none" spellcheck="false" autofocus value="">
    </div>
    <div class="mb-3">
      <div class="d-flex justify-content-between align-items-baseline mb-2">
        <label class="lbl" for="password">Password</label>
        <a href="forgot_password.php" class="auth-link">Forgot password?</a>
      </div>
      <div class="pw-wrap">
        <input class="form-control" type="password" id="password" name="password" placeholder="Enter your password" required <?= $prefill !== '' ? 'autofocus' : '' ?>>
        <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password"><i class="bi bi-eye"></i></button>
      </div>
    </div>
    <div class="form-check d-flex align-items-center gap-2 ps-0 mb-4">
      <input class="form-check-input m-0" type="checkbox" id="remember" name="remember" value="1">
      <label class="form-check-label" for="remember">Remember me</label>
    </div>
    <button class="btn btn-evenza" type="submit">Sign in</button>
  </form>

  <p class="auth-foot">Don’t have an account? <a href="register.php<?= $next ? '?next=' . urlencode($next) : '' ?>" class="auth-link strong">Register</a></p>

  <div class="auth-divider" role="separator"><span>or</span></div>

  <a href="events.php" class="btn-guest">Browse events as a guest</a>
</main>
<?php render_footer(); ?>
<script src="assets/js/auth.js"></script>
</body>
</html>