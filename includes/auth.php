<?php
// Include this at the top of EVERY page. It loads config, database, helpers and starts the session.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

session_set_cookie_params([
  'lifetime' => 0,
  'path'     => '/',
  'httponly' => true,
  'samesite' => 'Lax',
  'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

function is_logged_in(): bool { return !empty($_SESSION['user']); }

// Each role has its own home page after login.
function home_for_role(string $role): string {
  return $role === 'Administrator' ? 'dashboard.php' : 'participant.php';
}

// Visitors who are not signed in are sent to the login page.
function require_login(): void {
  if (!is_logged_in()) redirect('login.php');
  // Auto sign-out after 30 minutes of inactivity.
  if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
    flash('warning', 'You were signed out due to inactivity.');
    redirect('login.php');
  }
  $_SESSION['last_seen'] = time();
  header('Cache-Control: no-store'); // don't keep private pages in the browser cache after logout
}

// Only allow some roles on a page; anyone else goes to their own home page.
function require_role(array $roles): void {
  require_login();
  if (!in_array($_SESSION['user']['role'], $roles, true)) redirect(home_for_role($_SESSION['user']['role']));
}

/** Put a freshly authenticated user (a DB row) into the session. */
function sign_in(array $row): void {
  session_regenerate_id(true);
  $_SESSION['user'] = [
    'id'       => (int) $row['id'],
    'email'    => $row['email'],
    'name'     => $row['full_name'],
    'role'     => $row['role'],
    'initials' => initials($row['full_name']),
  ];
  $_SESSION['last_seen'] = time();
}

// ---- CSRF protection for every POST form ----
function csrf_token(): string {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_ok(): bool { return hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? ''); }
