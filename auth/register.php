<?php
require __DIR__ . '/../includes/auth.php';
if (is_logged_in()) {
    redirect(home_for_role($_SESSION['user']['role']));
}

$errors = [];
$name = trim($_POST['name'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$phone = normalize_phone((string) ($_POST['phone'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'] ?? '';
    if (!csrf_ok()) {
        $errors[] = 'Session expired. Please try again.';
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors[] = 'Please enter your full name.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($perr = phone_error($phone)) {
        $errors[] = $perr;
    }
    if (strlen($pass) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($pass !== ($_POST['confirm'] ?? '')) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            // DB QUERY: new accounts are always Participants. Admins are created directly in the database.
            db_run(
                'INSERT INTO users (full_name, email, password_hash, role, phone) VALUES (?, ?, ?, "Participant", ?)',
                [$name, $email, password_hash($pass, PASSWORD_DEFAULT), $phone],
            );
            $nx = safe_next($_GET['next'] ?? '');
            // Stay on the register page (clean URL) and show the success message there.
            $_SESSION['reg_done'] = true;
            redirect('auth/register.php' . ($nx ? '?next=' . urlencode($nx) : ''));
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors[] = 'That email is already registered.';
            }
            // UNIQUE(email)
            else {
                error_log($ex->getMessage());
                $errors[] = 'Something went wrong. Please try again.';
            }
        }
    }
}
$created = !empty($_SESSION['reg_done']); // one-time: shown once after sign-up
unset($_SESSION['reg_done']);
$nxq = safe_next($_GET['next'] ?? '');
$loginUrl = 'auth/login.php' . ($nxq ? '?next=' . urlencode($nxq) : '');
$pageTitle = 'Create account';
$layout = 'plain';
$bodyClass = 'auth-page';
require __DIR__ . '/../includes/header.php';
?>
<main class="auth-shell">
    <?php auth_hero(); ?>
    <div class="box auth-form">
        <h1 class="h4 fw-bold text-center mb-1">Create your account</h1>
        <p class="sub text-center mb-4">Join events and get your QR ticket</p>
        <?php foreach ($errors as $m): ?>
            <div class="alert alert-danger py-2 small mb-2"><?= e($m) ?></div>
        <?php endforeach; ?>
        <?php if ($created): ?>
            <div class="alert alert-success py-2 small mb-3">Account created. Please sign in.</div>
            <a href="<?= e($loginUrl) ?>" class="btn btn-evenza d-block text-center text-decoration-none">
                Go to sign in
            </a>
        <?php else: ?>
            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="lbl mb-2" for="name">Full name</label>
                    <input class="form-control" id="name" name="name" placeholder="Enter your full name" required maxlength="100" value="<?= e($name) ?>">
                </div>
                <div class="mb-3">
                    <label class="lbl mb-2" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" placeholder="Enter your email" required autocapitalize="none" spellcheck="false" value="<?= e($email) ?>">
                </div>
                <div class="mb-3">
                    <label class="lbl mb-2" for="phone">Phone number</label>
                    <input class="form-control" type="tel" id="phone" name="phone" placeholder="10 digits, e.g. 0771234567" required inputmode="numeric" pattern="[0-9]{10}" minlength="10" maxlength="10" title="Exactly 10 digits" data-phone value="<?= e($phone) ?>">
                </div>
                <div class="mb-3">
                    <label class="lbl mb-2" for="password">Password</label>
                    <div class="pw-wrap">
                        <input class="form-control" type="password" id="password" name="password" minlength="8" required placeholder="At least 8 characters" autocomplete="new-password">
                        <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="lbl mb-2" for="confirm">Confirm password</label>
                    <div class="pw-wrap">
                        <input class="form-control" type="password" id="confirm" name="confirm" placeholder="Confirm your password" minlength="8" required autocomplete="new-password">
                        <button type="button" class="pw-toggle" id="pwToggle2" aria-label="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
                <button class="btn btn-evenza" type="submit">Create account</button>
            </form>
            <p class="auth-foot">
                Already have an account?
                <a href="<?= e($loginUrl) ?>" class="auth-link strong">Sign in</a>
            </p>
            <div class="auth-divider" role="separator"><span>or</span></div>
            <a href="events.php" class="btn-guest">Browse events as a guest</a>
        <?php endif; ?>
    </div>
</main>
<?php
$pageScripts = ['assets/js/auth.js'];
require __DIR__ . '/../includes/footer.php';
