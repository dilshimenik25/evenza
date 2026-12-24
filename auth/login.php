<?php
require __DIR__ . '/../includes/auth.php';

$next = safe_next($_GET['next'] ?? '');
if (is_logged_in()) {
    redirect($next && $_SESSION['user']['role'] === 'Participant' ? $next : home_for_role($_SESSION['user']['role']));
}

// A real bcrypt hash of a random string. Used so the login takes the same time
// whether or not the email exists.
const DUMMY_HASH = '$2y$10$y2Edq1UDhuI8lfWxPdTSYeIk8gVLP6nD/kHy3jGVsyPBTaOmHLnWC';

const MAX_ATTEMPTS = 5; // wrong tries allowed
const LOCK_MINUTES = 30; // how long the account stays locked

// Notice shown above the form:  type = 'warn' (yellow) | 'lock' (red)
$notice = null; // ['type' => ..., 'title' => ..., 'text' => ...]
$used = 0; // how many attempts are used (drives the 5 bars)
$typedEmail = ''; // keep the email in the box after a failed attempt

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';

    // Account lock: max 5 wrong attempts, then locked for 30 minutes.
    // Attempts are stored in the login_attempts table (by email), so clearing cookies
    // or switching browsers does not reset the counter.
    if (!csrf_ok()) {
        $notice = ['type' => 'warn', 'title' => 'Session expired', 'text' => 'Please try again.'];
    } else {
        $typedEmail = $email;

        // DB QUERY: current attempt count + seconds left on the lock (if any)
        $la = db_row(
            'SELECT attempts, TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS wait_secs
                  FROM login_attempts WHERE email = ?',
            [$email],
        );

        if ($la && $la['wait_secs'] !== null && (int) $la['wait_secs'] > 0) {
            // Still locked: do not even check the password.
            $used = MAX_ATTEMPTS;
            $notice = [
                'type' => 'lock',
                'title' => 'Account temporarily locked',
                'text' => 'Your account is temporarily locked for your security.',
            ];
        } else {
            // Lock has expired (or never set): start counting from zero again.
            if ($la && $la['wait_secs'] !== null) {
                db_run('UPDATE login_attempts SET attempts = 0, locked_until = NULL WHERE email = ?', [$email]);
                $la = null;
            }
            $attempts = (int) ($la['attempts'] ?? 0);

            // DB QUERY: find the account by email
            $u = db_row('SELECT id, full_name, email, password_hash, role FROM users WHERE email = ?', [$email]);
            $ok = password_verify($pass, $u['password_hash'] ?? DUMMY_HASH) && $u;
            if ($ok) {
                db_run('DELETE FROM login_attempts WHERE email = ?', [$email]);
                sign_in($u);
                // "Remember me" ticked -> stay signed in for 30 days; otherwise make sure no old token stays.
                if (!empty($_POST['remember'])) {
                    remember_issue((int) $u['id']);
                } else {
                    remember_forget();
                }
                redirect($next && $u['role'] === 'Participant' ? $next : home_for_role($u['role']));
            }

            // Wrong email or password: count it.
            $attempts++;
            $used = $attempts;
            if ($attempts >= MAX_ATTEMPTS) {
                db_run(
                    'INSERT INTO login_attempts (email, attempts, locked_until)
                VALUES (?, ?, NOW() + INTERVAL ' .
                        LOCK_MINUTES .
                        ' MINUTE)
                ON DUPLICATE KEY UPDATE attempts = VALUES(attempts), locked_until = VALUES(locked_until)',
                    [$email, $attempts],
                );
                $notice = [
                    'type' => 'lock',
                    'title' => 'Account temporarily locked',
                    'text' =>
                        'Your account has been temporarily locked for your security. Please try again in ' .
                        LOCK_MINUTES .
                        ' minutes.',
                ];
            } else {
                db_run(
                    'INSERT INTO login_attempts (email, attempts) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE attempts = VALUES(attempts)',
                    [$email, $attempts],
                );
                $left = MAX_ATTEMPTS - $attempts;
                $notice = [
                    'type' => 'warn',
                    'title' => "That email or password doesn't match.",
                    'text' =>
                        $left === 1
                            ? 'This is your last attempt before your account is locked.'
                            : "You have $left attempts left.",
                ];
            }
        }
    }
}
$prefill = $typedEmail !== '' ? $typedEmail : '';
$remembered = false;
$pageTitle = 'Sign in';
$layout = 'plain';
$bodyClass = 'auth-page';
require __DIR__ . '/../includes/header.php';
?>
<main class="auth-shell">
    <?php auth_hero(); ?>
    <div class="box auth-form">
        <h1 class="h4 fw-bold text-center mb-1">Welcome back</h1>
        <p class="sub text-center mb-4">Sign in to your EvenzA account</p>
        <?= flash_render() ?>
        <?php if ($notice): ?>
            <div class="lg-notice <?= e($notice['type']) ?>" role="alert">
                <div class="lg-ic">
                    <i class="bi <?= $notice['type'] === 'lock' ? 'bi-lock-fill' : 'bi-exclamation-triangle-fill' ?>">
                    </i>
                </div>
                <div class="flex-grow-1">
                    <p class="lg-title"><?= e($notice['title']) ?></p>
                    <p class="lg-text"><?= e($notice['text']) ?></p>
                    <?php if ($used > 0): ?>
                        <div class="lg-dots" aria-hidden="true">
                            <?php for ($i = 1; $i <= MAX_ATTEMPTS; $i++): ?>
                                <span class="<?= $i <= $used ? 'on' : '' ?>"></span>
                            <?php endfor; ?>
                        </div>
                        <div class="lg-dots-label"><?= (int) $used ?> of <?= MAX_ATTEMPTS ?> attempts used</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="lbl mb-2" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" placeholder="Enter your email" required autocomplete="off" autocapitalize="none" spellcheck="false" <?= $prefill === '' ? 'autofocus' : '' ?> value="<?= e($prefill) ?>">
            </div>
            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-baseline mb-2">
                    <label class="lbl" for="password">Password</label>
                    <a href="auth/forgot_password.php" class="auth-link">Forgot password?</a>
                </div>
                <div class="pw-wrap">
                    <input class="form-control" type="password" id="password" name="password" placeholder="Enter your password" required <?= $prefill !== '' ? 'autofocus' : '' ?>>
                    <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <div class="form-check d-flex align-items-center gap-2 ps-0 mb-4">
                <input class="form-check-input m-0" type="checkbox" id="remember" name="remember" value="1">
                <label class="form-check-label" for="remember">Remember me</label>
            </div>
            <button class="btn btn-evenza" type="submit">Sign in</button>
        </form>
        <p class="auth-foot">
            Don’t have an account?
            <a href="auth/register.php<?= $next ? '?next=' . urlencode($next) : '' ?>" class="auth-link strong">
                Register
            </a>
        </p>
        <div class="auth-divider" role="separator"><span>or</span></div>
        <a href="events.php" class="btn-guest">Browse events as a guest</a>
    </div>
</main>
<?php
$pageScripts = ['assets/js/auth.js'];
require __DIR__ . '/../includes/footer.php';
