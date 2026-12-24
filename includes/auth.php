<?php
// Include this at the top of EVERY page. It loads config, database, helpers and starts the session.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();

function is_logged_in(): bool {
    return !empty($_SESSION['user']);
}

// ---- "Remember me": stay signed in for 30 days ----
const REMEMBER_DAYS = 30;

function remember_cookie_opts(int $expires): array {
    return [
        'expires' => $expires,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ];
}

/** Create a remember token for this user and set the cookie. */
function remember_issue(int $userId): void {
    db_run('DELETE FROM remember_tokens WHERE expires_at < NOW()'); // tidy old rows
    $selector = bin2hex(random_bytes(12)); // 24 chars, public id
    $token = bin2hex(random_bytes(32)); // secret
    $expires = time() + REMEMBER_DAYS * 86400;
    db_run(
        'INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at) VALUES (?, ?, ?, FROM_UNIXTIME(?))',
        [$userId, $selector, hash('sha256', $token), $expires],
    );
    setcookie('ev_remember', $selector . ':' . $token, remember_cookie_opts($expires));
}

/** Delete this browser's remember token and cookie (used on logout). */
function remember_forget(): void {
    $parts = explode(':', $_COOKIE['ev_remember'] ?? '');
    if (count($parts) === 2) {
        db_run('DELETE FROM remember_tokens WHERE selector = ?', [$parts[0]]);
    }
    setcookie('ev_remember', '', remember_cookie_opts(time() - 3600));
    unset($_COOKIE['ev_remember']);
}

/** If not signed in but a valid remember cookie exists, sign the user in. */
function remember_autologin(): void {
    if (is_logged_in() || empty($_COOKIE['ev_remember'])) {
        return;
    }
    $parts = explode(':', $_COOKIE['ev_remember']);
    if (count($parts) === 2) {
        $row = db_row(
            'SELECT t.token_hash, u.id, u.full_name, u.email, u.role
                   FROM remember_tokens t JOIN users u ON u.id = t.user_id
                   WHERE t.selector = ? AND t.expires_at > NOW()',
            [$parts[0]],
        );
        if ($row && hash_equals($row['token_hash'], hash('sha256', $parts[1]))) {
            db_run('DELETE FROM remember_tokens WHERE selector = ?', [$parts[0]]); // one-time use...
            sign_in($row);
            remember_issue((int) $row['id']); // ...replaced by a fresh one
            return;
        }
    }
    remember_forget(); // invalid, expired or tampered cookie
}

// Each role has its own home page after login.
function home_for_role(string $role): string {
    return $role === 'Administrator' ? 'admin/dashboard.php' : 'participant/dashboard.php';
}

// Visitors who are not signed in are sent to the login page.
function require_login(): void {
    if (!is_logged_in()) {
        redirect('auth/login.php');
    }
    // Auto sign-out after 30 minutes of inactivity.
    // (Skipped when the user ticked "Remember me".)
    if (empty($_COOKIE['ev_remember']) && isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('warning', 'You were signed out due to inactivity.');
        redirect('auth/login.php');
    }
    $_SESSION['last_seen'] = time();
    header('Cache-Control: no-store'); // don't keep private pages in the browser cache after logout
}

// Only allow some roles on a page; anyone else goes to their own home page.
function require_role(array $roles): void {
    require_login();
    if (!in_array($_SESSION['user']['role'], $roles, true)) {
        redirect(home_for_role($_SESSION['user']['role']));
    }
}

/** Put a freshly authenticated user (a DB row) into the session. */
function sign_in(array $row): void {
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $row['id'],
        'email' => $row['email'],
        'name' => $row['full_name'],
        'role' => $row['role'],
        'initials' => initials($row['full_name']),
    ];
    $_SESSION['last_seen'] = time();
}

remember_autologin(); // runs on every page, right after the session starts

// ---- CSRF protection for every POST form ----
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}
function csrf_ok(): bool {
    return hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '');
}
