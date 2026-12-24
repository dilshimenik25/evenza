<?php
// Private download of a school recommendation letter. Only the admin or the student who uploaded it can open it.
require __DIR__ . '/includes/auth.php'; require_login();
$id = (int)($_GET['id'] ?? 0);
$r  = db_row('SELECT user_id, waiver_file FROM registrations WHERE id = ? AND waiver_file IS NOT NULL', [$id]);
if (!$r || ($_SESSION['user']['role'] !== 'Administrator' && (int)$r['user_id'] !== (int)$_SESSION['user']['id'])) { http_response_code(404); exit('File not found.'); }
$path = APP_DIR . '/uploads/letters/' . basename((string)$r['waiver_file']);
if (!is_file($path)) { http_response_code(404); exit('File not found.'); }
$types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Disposition: inline; filename="recommendation_letter.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($path));
readfile($path);
