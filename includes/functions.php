<?php
// Small helpers shared by every page.

/** Escape text for safe output in HTML. */
function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function initials(string $name): string {
  $p = preg_split('/\s+/', trim($name));
  return strtoupper(substr($p[0], 0, 1) . (count($p) > 1 ? substr(end($p), 0, 1) : ''));
}

function greeting(): string {
  $h = (int) date('G');
  return $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
}

function fmt_time(string $t): string { return date('g:i A', strtotime($t)); }

/** Money in LKR, e.g. "LKR 1,500.00". A price of 0 shows as "Free". */
function fmt_lkr($n): string { $n = (float)$n; return $n <= 0 ? 'Free' : 'LKR ' . number_format($n, 2); }

/** Ticket types of an event: [['id'=>1,'name'=>'Early Bird','price'=>'17500.00'], ...]. Empty = free event. */
function ticket_types(int $eventId): array {
  return db_all('SELECT id,name,price FROM event_tickets WHERE event_id=? ORDER BY sort_order,id', [$eventId]);
}
/** Admin text "Name | price" (one per line) -> rows. Bad lines are ignored. */
function parse_tickets(string $txt): array {
  $out = [];
  foreach (preg_split('/\R/', $txt) as $line) {
    $parts = explode('|', $line);
    if (count($parts) < 2) continue;
    $name = trim($parts[0]); $price = (float) str_replace([',', 'LKR', 'Rs.', 'Rs'], '', trim($parts[1]));
    if ($name !== '' && $price >= 0 && count($out) < 8) $out[] = [mb_substr($name, 0, 80), $price];
  }
  return $out;
}
function tickets_to_text(array $t): string {
  return implode("\n", array_map(fn($r) => $r['name'] . ' | ' . rtrim(rtrim(number_format((float)$r['price'], 2, '.', ''), '0'), '.'), $t));
}
/** Short price text for headers: Free / LKR 17,500.00 / From LKR 17,500.00 */
function price_label(array $t): string {
  if (!$t) return 'Free';
  $min = min(array_map(fn($r) => (float)$r['price'], $t));
  return (count($t) > 1 ? 'From ' : '') . fmt_lkr($min);
}

/** Safe multi-line text for event descriptions (escapes HTML, keeps line breaks). */
function format_description(string $t): string {
  $t = trim($t);
  return $t === '' ? '<span class="text-muted">The organizer has not added a description for this event yet.</span>' : nl2br(e($t), false);
}

function redirect(string $url): void { header('Location: ' . $url); exit; }

/** One-time messages shown after a redirect (needs the session to be started). */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flash_render(): string {
  $out = '';
  foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
  
$out .= '<div class="alert alert-' . e($type) . ' alert-dismissible fade show py-1 px-2 small d-inline-block" role="alert" style="font-size:.8rem">'
      . e($msg) . '<button type="button" class="btn-close btn-sm ms-2 p-2" style="position:static;font-size:.6rem" data-bs-dismiss="alert" aria-label="Close"></button></div>';

}

  unset($_SESSION['flash']);
  return $out;
}

/** Only allow "event.php?id=N" as a post-login destination (prevents open redirects). */
function safe_next(?string $n): string { return preg_match('/^event\.php\?(scan=1&)?id=\d+(&scan=1)?$/', (string)$n) ? $n : ''; }

/** E-signature for a certificate (used by e-mails, the certificate and verify.php). */
function cert_sig(string $code, string $issued): string {
  return strtoupper(substr(hash_hmac('sha256', $code . '|' . $issued, CERT_SECRET), 0, 16));
}

/** 10-character ticket code (this is what the ticket QR code contains). */
function new_ticket_code(): string { return strtoupper(bin2hex(random_bytes(5))); }

/* ===================== QR CHECK-IN (used by checkin.php and the dashboard) ===================== */

/**
 * Check one ticket in. $raw is what the QR code / keyboard gave us (the 10-character ticket code).
 * $eventId > 0 means "this door is for ONE event": tickets of other events are refused.
 * Returns ['ok'=>bool, 'level'=>success|info|warning|danger, 'msg'=>string, 'who','event','ticket','time','status'].
 */
function checkin_ticket(string $raw, int $eventId = 0): array {
  $raw = trim($raw);
  if ($raw === '') return ['ok' => false, 'level' => 'danger', 'msg' => 'Scan a ticket or type the ticket code first.'];
  if (preg_match('~^https?://~i', $raw))
    return ['ok' => false, 'level' => 'danger', 'msg' => 'That is an event QR code, not a ticket. Scan the participant’s ticket QR.'];
  $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));

  $r = db_row('SELECT r.id, r.status, r.payment_status, r.ticket_name, r.event_id,
                      e.title, e.event_date, e.start_time, u.full_name
                 FROM registrations r
                 JOIN events e ON e.id = r.event_id
                 JOIN users  u ON u.id = r.user_id
                WHERE r.ticket_code = ?', [$code]);
  if (!$r) return ['ok' => false, 'level' => 'danger', 'msg' => 'Ticket not found. This code is not registered.'];

  $base = ['who' => $r['full_name'], 'event' => $r['title'], 'ticket' => (string)($r['ticket_name'] ?? '')];
  if ($eventId && (int)$r['event_id'] !== $eventId)
    return $base + ['ok' => false, 'level' => 'danger', 'msg' => 'Wrong event. This ticket is for “' . $r['title'] . '”.'];
  if ($r['status'] !== 'Approved')
    return $base + ['ok' => false, 'level' => 'warning', 'msg' => $r['full_name'] . ' is not approved yet (payment / approval pending).'];
  if ($r['event_date'] !== date('Y-m-d'))
    return $base + ['ok' => false, 'level' => 'warning', 'msg' => 'This ticket is for ' . date('M j, Y', strtotime($r['event_date'])) . ', not today.'];

  $done = db_row('SELECT checked_in_at, status FROM attendance WHERE registration_id = ?', [$r['id']]);
  if ($done)
    return $base + ['ok' => false, 'level' => 'info', 'time' => date('g:i A', strtotime($done['checked_in_at'])), 'status' => $done['status'],
                    'msg' => 'Already checked in at ' . date('g:i A', strtotime($done['checked_in_at'])) . '.'];

  // More than 15 minutes after the start time counts as Late.
  $late = time() > strtotime($r['event_date'] . ' ' . $r['start_time']) + 15 * 60;
  try {
    db_run('INSERT INTO attendance (registration_id, checked_in_at, status) VALUES (?, NOW(), ?)', [$r['id'], $late ? 'Late' : 'Present']);
  } catch (PDOException $ex) {
    if ($ex->getCode() === '23000') return $base + ['ok' => false, 'level' => 'info', 'msg' => 'Already checked in.']; // two scans at once
    error_log($ex->getMessage());
    return $base + ['ok' => false, 'level' => 'danger', 'msg' => 'Database error. Please try again.'];
  }
  return $base + ['ok' => true, 'level' => $late ? 'warning' : 'success', 'status' => $late ? 'Late' : 'Present', 'time' => date('g:i A'),
                  'msg' => $r['full_name'] . ' checked in' . ($late ? ' (late).' : '.')];
}

/** Numbers + lists for the check-in screen. $eventId 0 = every event happening today. */
function checkin_feed(int $eventId = 0): array {
  $w = $eventId ? 'r.event_id = ?' : 'e.event_date = CURDATE()';
  $p = $eventId ? [$eventId] : [];
  $from = 'FROM registrations r JOIN events e ON e.id = r.event_id JOIN users u ON u.id = r.user_id LEFT JOIN attendance a ON a.registration_id = r.id';

  $row = db_row("SELECT SUM(r.status = 'Approved') AS expected,
                        SUM(a.status = 'Present') AS present,
                        SUM(a.status = 'Late') AS late $from WHERE $w", $p) ?: [];
  $expected = (int)($row['expected'] ?? 0); $present = (int)($row['present'] ?? 0); $late = (int)($row['late'] ?? 0);

  $recent = array_map(fn($x) => [
      'name' => $x['full_name'], 'event' => $x['title'], 'code' => $x['ticket_code'],
      'time' => date('g:i A', strtotime($x['checked_in_at'])), 'status' => $x['status'],
    ], db_all("SELECT u.full_name, e.title, r.ticket_code, a.checked_in_at, a.status $from
                WHERE $w AND a.id IS NOT NULL ORDER BY a.checked_in_at DESC, a.id DESC LIMIT 12", $p));
  $waiting = db_all("SELECT u.full_name AS name, e.title AS event, r.ticket_code AS code, COALESCE(r.ticket_name,'') AS ticket $from
                      WHERE $w AND r.status = 'Approved' AND a.id IS NULL ORDER BY u.full_name LIMIT 300", $p);
  return ['expected' => $expected, 'present' => $present, 'late' => $late,
          'in' => $present + $late, 'left' => max(0, $expected - $present - $late),
          'recent' => $recent, 'waiting' => $waiting];
}

/** Full web address of an event's public page (this is what the event QR code contains). */
function event_url(int $id): string {
  $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
  $path   = '/event.php?scan=1&id=' . $id;

  // Opened from another address (a Wi-Fi IP or a real domain)? A phone can use the same address.
  if (!preg_match('/^(localhost|127\.|\[?::1)/i', $host)) return $scheme . '://' . $host . $dir . $path;

  // Opened as "localhost": a phone cannot reach that, so try this computer's Wi-Fi address first,
  // then the MAIL_BASE_URL from config.php.
  $port = preg_match('/:(\d+)$/', $host, $m) ? ':' . $m[1] : '';
  $ip   = @gethostbyname((string) gethostname());
  if ($ip && filter_var($ip, FILTER_VALIDATE_IP) && strpos($ip, '127.') !== 0) return $scheme . '://' . $ip . $port . $dir . $path;
  if (defined('MAIL_BASE_URL') && MAIL_BASE_URL !== '') return rtrim(MAIL_BASE_URL, '/') . $path;
  return $scheme . '://' . $host . $dir . $path;
}

/** The EvenzA "E" logo. */
function logo_svg(): string {
  return '<svg viewBox="0 0 64 64" aria-hidden="true">'
   . '<rect x="14" y="14" width="12" height="36" rx="4" fill="#fff"/>'
   . '<rect x="19" y="14" width="30" height="9" rx="4" fill="#fff"/>'
   . '<rect x="19" y="27.5" width="20" height="9" rx="4" fill="#fff" opacity=".6"/>'
   . '<rect x="19" y="41" width="30" height="9" rx="4" fill="#fff"/>'
   . '<circle cx="47" cy="32" r="3.5" fill="#fde68a"/></svg>';
}

/** Shared <head>. $title appears in the browser tab. Everything uses ONE stylesheet: assets/css/style.css */
function render_head(string $title): void { ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> – EvenzA</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
</head>
<?php }

/** Footer shared by EVERY page: "© 2026 EvenzA. All rights reserved." */
function render_footer(): void { ?>
<footer class="site-footer">© <?= date('Y') ?> EvenzA. All rights reserved.</footer>
<?php }

/** Top header bar shared by the signed-in pages (admin + participant). */
/** The signed-in user's profile picture path (cached in the session; loaded from the DB the first time). */
function user_picture(): ?string {
  if (empty($_SESSION['user'])) return null;
  if (!array_key_exists('picture', $_SESSION['user'])) {
    $r = db_row('SELECT profile_picture FROM users WHERE id = ?', [(int)$_SESSION['user']['id']]);
    $_SESSION['user']['picture'] = $r['profile_picture'] ?? null;
  }
  return $_SESSION['user']['picture'] ?: null;
}
/** Round avatar: the profile picture if there is one, otherwise the initials. */
function avatar_html(array $u): string {
  $pic = user_picture();
  if ($pic) return '<div class="avatar"><img src="' . e($pic) . '" alt=""></div>';
  return '<div class="avatar">' . e($u['initials'] ?? '') . '</div>';
}
/** Avatar + name + role, shown at the right of every top bar. */
function topbar_user(array $u): string {
  return '<div class="d-flex align-items-center gap-2">' . avatar_html($u)
       . '<div class="d-none d-md-block small lh-sm"><b>' . e($u['name'] ?? '') . '</b><br><span class="sub">' . e($u['role'] ?? '') . '</span></div></div>';
}

function render_topbar(string $sub, string $title): void {
  $u = $_SESSION['user'] ?? ['initials' => '', 'name' => '', 'role' => ''];
  ?>
<header class="topbar">
  <div><div class="sub"><?= e($sub) ?></div><div class="fw-semibold"><?= e($title) ?></div></div>
  <div class="d-flex align-items-center gap-2">
    <?= avatar_html($u) ?>
    <div class="d-none d-md-block small lh-sm"><b><?= e($u['name']) ?></b><br><span class="sub"><?= e($u['role']) ?></span></div>
  </div>
</header>
<?php }

/** Dark sidebar used by the admin and participant dashboards.
 *  $menu rows: [label, icon, href, active?]  */
function render_sidebar(array $menu, array $user): void { ?>
<aside class="sidebar">
  <div class="brand">
    <div class="logo-icon"><?= logo_svg() ?></div>
    <div><b>EvenzA</b><small>EVENT &amp; ATTENDANCE</small></div>
  </div>
  <div class="side-label">WORKSPACE</div>
  <?php foreach ($menu as $m): ?>
    <a href="<?= e($m[2]) ?>" class="side-link <?= !empty($m[3]) ? 'active' : '' ?>"><i class="bi <?= e($m[1]) ?>"></i><?= e($m[0]) ?></a>
  <?php endforeach; ?>
  <div class="side-label">MORE</div>
  <a href="events.php" class="side-link"><i class="bi bi-globe2"></i>Public events page</a>
  <div class="side-user">
    <?= avatar_html($user) ?>
    <div><?= e($user['name']) ?><small><?= e($user['role']) ?></small></div>
    <form method="post" action="logout.php" class="ms-auto m-0">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-sm p-0 border-0 text-secondary" title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right fs-5"></i></button>
    </form>
  </div>
</aside>
<?php }