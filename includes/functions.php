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


/* ===================== MULTI-SEAT BOOKINGS ===================== */
/* One registration row = ONE seat (own QR + own check-in). Seats bought together share a booking_ref.
   School students can request ONE free seat by uploading a recommendation letter (waiver_status). */

/** What this user already holds for an event. */
function seat_booking_state(int $eventId, int $uid): array {
  $r = db_row('SELECT COUNT(*) AS seats,
                      COALESCE(SUM(payment_status <> "Paid" AND waiver_status <> "Pending"),0) AS unpaid_seats,
                      COALESCE(SUM(IF(payment_status <> "Paid" AND waiver_status <> "Pending", amount_due, 0)),0) AS unpaid_amount,
                      COALESCE(SUM(waiver_status = "Pending"),0) AS waiver_pending
                 FROM registrations WHERE event_id = ? AND user_id = ?', [$eventId, $uid]) ?: [];
  $code = db_val('SELECT ticket_code FROM registrations WHERE event_id = ? AND user_id = ? AND payment_status <> "Paid" AND waiver_status <> "Pending" ORDER BY id LIMIT 1', [$eventId, $uid]);
  return ['seats' => (int)($r['seats'] ?? 0), 'unpaid_seats' => (int)($r['unpaid_seats'] ?? 0),
          'unpaid_amount' => (float)($r['unpaid_amount'] ?? 0), 'unpaid_code' => (string)($code ?: ''),
          'waiver_pending' => (int)($r['waiver_pending'] ?? 0)];
}

/** Save a school recommendation letter (PDF only, max 5 MB). Returns [relative path|null, error|null]. */
function store_letter(?array $f, int $uid): array {
  if (!$f || empty($f['name']) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']))
    return [null, 'Please attach your school recommendation letter.'];
  if ($f['size'] > 5 * 1024 * 1024) return [null, 'The letter must be 5 MB or smaller.'];
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
  $ok   = ['application/pdf' => 'pdf'];
  if (!isset($ok[$mime]) || strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'pdf') return [null, 'Please upload the letter as a PDF file.'];
  $dir = __DIR__ . '/../uploads/letters';
  if (!is_dir($dir)) { @mkdir($dir, 0755, true); @file_put_contents($dir . '/.htaccess', "Require all denied\n"); }
  $name = 'letter_' . $uid . '_' . bin2hex(random_bytes(6)) . '.' . $ok[$mime];
  if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) return [null, 'Could not save the file. Please try again.'];
  return ['uploads/letters/' . $name, null];
}

/** The booking card / status a signed-in participant sees on an event page (used by both views of event.php). */
function participant_action_html(array $ev, array $tickets, int $left, int $uid, bool $scan = false): string {
  $bk    = seat_booking_state((int)$ev['id'], $uid);
  $allow = max(0, MAX_SEATS_PER_BOOKING - $bk['seats']);
  $w     = $scan ? ' w-100' : '';
  $view  = '<a href="my_tickets.php" class="btn btn-outline-secondary' . $w . '">You hold ' . $bk['seats'] . ' seat(s) · View tickets</a>';

  if ($bk['unpaid_seats'])
    return '<a href="payment.php?code=' . rawurlencode($bk['unpaid_code']) . '" class="btn btn-evenza' . $w . '">'
         . (int)$bk['unpaid_seats'] . ' seat(s) reserved · Pay ' . e(fmt_lkr($bk['unpaid_amount'])) . '</a>';
  if ($bk['waiver_pending'])
    return '<div class="book-note"><i class="bi bi-hourglass-split me-1"></i>Your school-student request is <b>waiting for admin approval</b>.</div>'
         . '<a href="my_tickets.php" class="btn btn-outline-secondary' . $w . '">View request status</a>';
  if ($left <= 0) return $bk['seats'] ? $view : '<button class="btn btn-secondary' . $w . '" disabled>Fully booked</button>';
  if ($allow <= 0) return $view;

  $max = min($allow, $left);
  $hasPaid = false; foreach ($tickets as $t) if ((float)$t['price'] > 0) $hasPaid = true;
  $canSchool = $hasPaid && $bk['seats'] === 0;          // free seat only on a first booking of a paid event
  $first = $tickets ? (float)$tickets[0]['price'] : 0.0;

  ob_start(); ?>
<form method="post" action="browse_events.php" enctype="multipart/form-data" class="book-card" id="bookForm" data-max="<?= (int)$max ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="register"><input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
  <div class="book-title"><i class="bi bi-ticket-perforated me-2"></i><?= $bk['seats'] ? 'Book more seats' : 'Book your seats' ?></div>

  <?php if (count($tickets) > 1): ?>
    <div class="book-lbl">Ticket type</div>
    <div class="ticket-pick mb-3">
      <?php foreach ($tickets as $i => $t): ?>
        <label class="ticket-opt"><input type="radio" name="ticket_id" value="<?= (int)$t['id'] ?>" data-price="<?= e((string)(float)$t['price']) ?>" <?= $i === 0 ? 'checked' : '' ?>>
          <span><b><?= e($t['name']) ?></b><em><?= e(fmt_lkr($t['price'])) ?></em></span></label>
      <?php endforeach; ?>
    </div>
  <?php elseif ($tickets): ?>
    <input type="hidden" name="ticket_id" value="<?= (int)$tickets[0]['id'] ?>" data-price="<?= e((string)$first) ?>">
  <?php endif; ?>

  <?php if ($canSchool): ?>
    <div class="book-lbl">How will you pay?</div>
    <div class="pay-choice mb-3">
      <label class="ticket-opt"><input type="radio" name="pay_method" value="pay" checked><span><b><i class="bi bi-credit-card me-1"></i>Pay online</b><em>Visa / Mastercard</em></span></label>
      <label class="ticket-opt" id="schoolOpt"><input type="radio" name="pay_method" value="school"><span><b><i class="bi bi-mortarboard me-1"></i>School student</b><em>No payment</em></span></label>
    </div>
    <div class="school-box mb-3" id="schoolBox" hidden>
      <div class="small mb-2">Upload your <b>school recommendation letter</b>. An admin will check it. If approved, your ticket is <b>free</b> (1 seat per student).</div>
      <input class="form-control form-control-sm" type="file" name="letter" id="letterFile" accept="application/pdf,.pdf">
      <div class="sub mt-1">PDF only · max 5 MB</div>
    </div>
  <?php endif; ?>

  <div class="book-row" id="seatRow">
    <div><div class="book-lbl mb-0">Seats</div><div class="sub">Each seat gets its own QR ticket · max <?= (int)$max ?></div></div>
    <div class="stepper">
      <button type="button" data-step="-1" aria-label="Fewer seats"><i class="bi bi-dash-lg"></i></button>
      <input type="text" name="quantity" value="1" readonly aria-label="Number of seats">
      <button type="button" data-step="1" aria-label="More seats"><i class="bi bi-plus-lg"></i></button>
    </div>
  </div>

  <div class="book-total"><span>Total</span><b id="bookTotal"><?= e(fmt_lkr($first)) ?></b></div>
  <button class="btn btn-evenza w-100 book-submit" type="submit"><i class="bi bi-check2-circle me-1"></i><span id="bookBtnText"><?= $scan ? 'Join this event' : 'Reserve seats' ?></span></button>
</form>
<?php if ($bk['seats']): ?><div class="mt-2"><?= $view ?></div><?php endif;
  return ob_get_clean();
}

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
                      e.title, e.event_date, e.start_time,
                      IF(r.guest_name IS NULL, u.full_name, CONCAT(r.guest_name, " · ", u.full_name)) AS full_name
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
    ], db_all("SELECT IF(r.guest_name IS NULL, u.full_name, CONCAT(r.guest_name, ' · ', u.full_name)) AS full_name, e.title, r.ticket_code, a.checked_in_at, a.status $from
                WHERE $w AND a.id IS NOT NULL ORDER BY a.checked_in_at DESC, a.id DESC LIMIT 12", $p));
  $waiting = db_all("SELECT IF(r.guest_name IS NULL, u.full_name, CONCAT(r.guest_name, ' · ', u.full_name)) AS name, e.title AS event, r.ticket_code AS code, COALESCE(r.ticket_name,'') AS ticket $from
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