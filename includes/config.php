<?php
// Database settings. Change these to match your server (XAMPP/WAMP defaults shown).
const DB_HOST = 'localhost';
const DB_NAME = 'evenza';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

// Set to false on a live server so errors are logged, not shown.
const APP_DEBUG = false;

// Your site's address, used inside QR codes and e-mails so phones can open it.
// Leave '' while testing on your own computer. To scan QR codes with a phone on the same Wi-Fi,
// run `ipconfig`, find your IPv4 address, and set e.g. 'http://192.168.1.10/evenza'
// When hosted online, use your real domain, e.g. 'https://yourdomain.lk/evenza'
const MAIL_BASE_URL = '';

// Certificate e-signature key (CERT_SECRET) is kept in secret.php, which Git ignores.
require __DIR__ . '/secret.php';

// Name and title printed under the signature on every certificate. Change these to your organiser.
const CERT_SIGNER_NAME = 'Nimal Perera';
const CERT_SIGNER_TITLE = 'Event Director, EvenzA';

// Where the project lives. APP_DIR = folder on disk, APP_URL = web path (e.g. "/evenza"), correct from any sub-folder.
define('APP_DIR', dirname(__DIR__));
(function () {
    $root = str_replace('\\', '/', (string) realpath(APP_DIR));
    $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $url = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
    if ($script !== '' && strpos($script, $root . '/') === 0) {
        for ($i = substr_count(substr($script, strlen($root) + 1), '/'); $i > 0; $i--) {
            $url = dirname($url);
        }
    }
    define('APP_URL', rtrim(str_replace('\\', '/', $url), '/'));
})();

date_default_timezone_set('Asia/Colombo');
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

const MAX_SEATS_PER_BOOKING = 10;
