<?php
require __DIR__ . '/../includes/auth.php';

// Only accept POST (with CSRF token) so a random link can't sign people out.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    // Wipe the user data and issue a fresh session id, then leave a one-time
    // flash message so the URL stays clean: just auth/login.php
    remember_forget(); // delete the "Remember me" token + cookie
    $_SESSION = [];
    session_regenerate_id(true);

    redirect('auth/login.php');
}
redirect(is_logged_in() ? home_for_role($_SESSION['user']['role']) : 'auth/login.php');
