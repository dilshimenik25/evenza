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
/** Last day of an event row (a one-day event has no end_date). */
function ev_last_day(array $e): string { return (string)(($e['end_date'] ?? '') ?: $e['event_date']); }
/** Number of days an event runs (1 for a normal event). */
function ev_days(array $e): int { return (int)round((strtotime(ev_last_day($e)) - strtotime($e['event_date'])) / 86400) + 1; }
/** "13 March 2027" or "13 – 15 March 2027" or "30 Jan – 1 Feb 2027" (use $long for weekday + full month on one-day events). */
function ev_dates(array $e, bool $long = false): string {
  $a = strtotime($e['event_date']); $b = strtotime(ev_last_day($e));
  if ($a === $b) return $long ? date('l, j F Y', $a) : date('j M Y', $a);
  if (date('Y-m', $a) === date('Y-m', $b)) return date('j', $a) . ' – ' . date('j M Y', $b);
  if (date('Y', $a) === date('Y', $b))     return date('j M', $a) . ' – ' . date('j M Y', $b);
  return date('j M Y', $a) . ' – ' . date('j M Y', $b);
}
/** Daily time range of an event row, with "each day" for multi-day events. */
function ev_time(array $e): string {
  $t = fmt_range($e['start_time'], $e['end_time'] ?? null);
  return ev_days($e) > 1 ? $t . ' each day' : $t;
}
/** Is the event on today (today falls between the first and last day)? */
function ev_is_today(array $e): bool { $t = date('Y-m-d'); return $e['event_date'] <= $t && ev_last_day($e) >= $t; }
/** Has the event finished (its LAST day is before today)? */
function ev_is_past(array $e): bool {
  // Finished = its last day AND its end time have passed (an event on 17 Dec 10-11 AM is over from 11:00 AM that day).
  $end = ev_last_day($e) . ' ' . substr((string)($e['end_time'] ?? '23:59:59'), 0, 8);
  if (strlen($end) === 16) $end .= ':00';
  return $end <= date('Y-m-d H:i:s');
}
/** SQL: the event (alias e) has finished, using the current date AND time. */
const SQL_EVENT_ENDED = "TIMESTAMP(COALESCE(e.end_date, e.event_date), COALESCE(e.end_time, '23:59:59')) <= NOW()";

/** "9:00 AM – 12:30 PM" (or "9:00 AM onwards" for an old event that has no end time). */
function fmt_range(string $start, ?string $end): string {
  return $end ? fmt_time($start) . ' – ' . fmt_time($end) : fmt_time($start) . ' onwards';
}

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

/** Redirect to a page given relative to the project root, e.g. redirect('admin/events.php'). */
function redirect(string $url): void {
  if (!preg_match('#^([a-z][a-z0-9+.-]*:|/)#i', $url)) $url = APP_URL . '/' . $url;
  header('Location: ' . $url); exit;
}

/** One-time messages shown after a redirect (needs the session to be started). */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flash_render(): string {
  $icons = ['success' => 'bi-check-circle-fill', 'danger' => 'bi-exclamation-octagon-fill', 'warning' => 'bi-exclamation-triangle-fill', 'info' => 'bi-info-circle-fill'];
  $out = '';
  foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
    $t = isset($icons[$type]) ? $type : 'info';
    $out .= '<div class="flash flash-' . $t . '" role="alert"><i class="bi ' . $icons[$t] . ' flash-ico"></i>'
          . '<div class="flash-msg">' . e($msg) . '</div>'
          . '<button type="button" class="flash-x" aria-label="Close" onclick="this.parentNode.remove()"><i class="bi bi-x-lg"></i></button></div>';
  }
  unset($_SESSION['flash']);
  return $out;
}

/** Only allow "event.php?id=N" as a post-login destination (prevents open redirects). */
function safe_next(?string $n): string { return preg_match('/^event\.php\?(scan=1&)?id=\d+(&scan=1)?$/', (string)$n) ? $n : ''; }

/** E-signature for a certificate (used by e-mails, the certificate and verify.php). */
/** Name printed for one seat: the name typed for a guest seat, otherwise the account holder's name.
 *  (Older bookings stored the placeholder "Seat 2 of 4" in guest_name, which counts as no name.) */
function seat_name(?string $guest, ?string $account): string {
  $account = (string)$account;
  $guest = trim((string)$guest);
  return ($guest === '' || preg_match('/^Seat \d+ of \d+$/i', $guest)) ? $account : $guest;
}

function cert_sig(string $code, string $issued): string {
  return strtoupper(substr(hash_hmac('sha256', $code . '|' . $issued, CERT_SECRET), 0, 16));
}

/** 10-character ticket code (this is what the ticket QR code contains). */
function new_ticket_code(): string { return strtoupper(bin2hex(random_bytes(5))); }


/* ===================== PHONE NUMBERS (always exactly 10 digits) ===================== */

/** Keep digits only: "077-123 4567" -> "0771234567". */
function normalize_phone(string $raw): string { return preg_replace('/\D+/', '', $raw); }

/** Error text if the phone is not exactly 10 digits, otherwise null. Use normalize_phone() before saving. */
function phone_error(string $raw): ?string {
  $d = normalize_phone($raw);
  if ($d === '')            return 'Enter your phone number (10 digits).';
  if (strlen($d) !== 10)    return 'Phone number must be exactly 10 digits (for example 0771234567).';
  return null;
}

/* ===================== EVENTS: soft delete, publish lock, categories ===================== */
/* SQL pieces used in every event query.  "Live" = not deleted.  "Public" = live AND published. */
const SQL_EVENT_PUBLIC = "e.deleted_at IS NULL AND e.status = 'Published'";

/** All category names for the check boxes (A to Z). */
function event_categories(): array {
  return array_column(db_all('SELECT name FROM event_categories ORDER BY name'), 'name');
}
/** "Workshop, Career" -> ['Workshop','Career'] */
function split_categories(string $c): array {
  return array_values(array_filter(array_map('trim', explode(',', $c)), fn($x) => $x !== ''));
}
/** Clean a category name typed by the admin (letters, numbers, spaces and a few symbols; no commas). */
function clean_category(string $c): string {
  $c = trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', $c)));
  return mb_substr($c, 0, 40);
}
/** Small pills, one per category. */
function category_pills(string $c): string {
  $o = '';
  foreach (split_categories($c) as $x) $o .= '<span class="pill">' . e($x) . '</span> ';
  return trim($o);
}

/** ORDER BY for event lists: today and upcoming first (soonest at the top), completed events at the bottom (most recent first). */
const SQL_EVENT_ORDER_SMART = 'ORDER BY (COALESCE(e.end_date, e.event_date) < CURDATE()) ASC,
                                        CASE WHEN COALESCE(e.end_date, e.event_date) >= CURDATE() THEN e.event_date END ASC,
                                        CASE WHEN COALESCE(e.end_date, e.event_date) <  CURDATE() THEN COALESCE(e.end_date, e.event_date) END DESC,
                                        e.start_time ASC, e.id ASC';

/* ===================== SCHOOL-STUDENT SEATS ===================== */
/** Biggest number of free seats one teacher / school can ask for in one request. */
const MAX_SCHOOL_SEATS = 50;

/** Has an admin already approved a school-student request of this user for this event? Then no further payment/booking is offered. */
function has_school_approval(int $eventId, int $uid): bool {
  return (int)db_val('SELECT COUNT(*) FROM registrations WHERE event_id=? AND user_id=? AND waiver_status="Approved"', [$eventId, $uid]) > 0;
}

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
  $schoolOk = has_school_approval((int)$ev['id'], $uid);
  $w     = $scan ? ' w-100' : '';
  $view  = '<a href="participant/my_tickets.php" class="btn btn-outline-secondary' . $w . '">You hold ' . $bk['seats'] . ' seat(s) · View tickets</a>';

  // School-student request already approved: the seats are free, so there is nothing more to pay or book for this event.
  if ($schoolOk)
    return '<div class="book-note"><i class="bi bi-patch-check me-1"></i>Your <b>school-student request is approved</b>: your seats are free. No payment is needed for this event.</div>'
         . '<a href="participant/my_tickets.php" class="btn btn-outline-secondary' . $w . '">View my tickets (' . $bk['seats'] . ' seat' . ($bk['seats'] === 1 ? '' : 's') . ')</a>';
  if ($bk['unpaid_seats'])
    return '<a href="participant/payment.php?code=' . rawurlencode($bk['unpaid_code']) . '" class="btn btn-evenza' . $w . '">'
         . (int)$bk['unpaid_seats'] . ' seat(s) reserved · Pay ' . e(fmt_lkr($bk['unpaid_amount'])) . '</a>';
  if ($bk['waiver_pending'])
    return '<div class="book-note"><i class="bi bi-hourglass-split me-1"></i>Your school-student request for <b>' . (int)$bk['waiver_pending'] . ' seat(s)</b> is <b>waiting for admin approval</b>.</div>'
         . '<a href="participant/my_tickets.php" class="btn btn-outline-secondary' . $w . '">View request status</a>';
  if ($left <= 0) return $bk['seats'] ? $view : '<button class="btn btn-secondary' . $w . '" disabled>Fully booked</button>';
  if ($allow <= 0) return $view;

  $max = min($allow, $left);
  $hasPaid = false; foreach ($tickets as $t) if ((float)$t['price'] > 0) $hasPaid = true;
  $canSchool = $hasPaid && !empty($ev['student_event']) && $bk['seats'] === 0;   // only on events marked "for school students", paid tickets, first booking
  $first = $tickets ? (float)$tickets[0]['price'] : 0.0;

  ob_start(); ?>
<form method="post" action="participant/browse_events.php" enctype="multipart/form-data" class="book-card" id="bookForm" data-holder="<?= e($_SESSION['user']['name'] ?? '') ?>" data-max="<?= (int)$max ?>" data-school-max="<?= (int)min(MAX_SCHOOL_SEATS, $left) ?>">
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
      <div class="small mb-2">Upload the <b>school recommendation letter</b>. An admin will check it. If approved, the seats are <b>free</b>. Teachers can ask for one seat per student: choose the number of seats below.</div>
      <input class="form-control form-control-sm" type="file" name="letter" id="letterFile" accept="application/pdf,.pdf">
      <div class="sub mt-1">PDF only · max 5 MB · up to <?= (int)min(MAX_SCHOOL_SEATS, $left) ?> seats</div>
    </div>
  <?php endif; ?>

  <div class="book-row" id="seatRow">
    <div><div class="book-lbl mb-0">Seats</div><div class="sub">One QR ticket covers all your seats · max <span id="seatMax"><?= (int)$max ?></span></div></div>
    <div class="stepper">
      <button type="button" data-step="-1" aria-label="Fewer seats"><i class="bi bi-dash-lg"></i></button>
      <input type="text" name="quantity" value="1" readonly aria-label="Number of seats">
      <button type="button" data-step="1" aria-label="More seats"><i class="bi bi-plus-lg"></i></button>
    </div>
  </div>

  <div id="seatNames" class="seat-names" hidden></div>

  <div class="book-total"><span>Total</span><b id="bookTotal"><?= e(fmt_lkr($first)) ?></b></div>
  <button class="btn btn-evenza w-100 book-submit" type="submit"><i class="bi bi-check2-circle me-1"></i><span id="bookBtnText"><?= $scan ? 'Join this event' : 'Reserve seats' ?></span></button>
</form>
<?php if ($bk['seats']): ?><div class="mt-2"><?= $view ?></div><?php endif;
  return ob_get_clean();
}

/* ===================== QR CHECK-IN (used by admin/checkin.php and the dashboard) ===================== */

/**
 * Check a ticket in. ONE QR code covers a whole booking (for example 10 seats), so one scan admits the group.
 * $raw   = what the QR code / keyboard gave us (the 10-character ticket code of the booking).
 * $admit = optional: admit only this many seats now (the rest can arrive and be scanned again later). 0 = all remaining seats.
 * $eventId > 0 means "this door is for ONE event": tickets of other events are refused.
 * Returns ['ok'=>bool, 'level'=>success|info|warning|danger, 'msg'=>string, 'who','event','ticket','time','status','seats'].
 */
function checkin_ticket(string $raw, int $eventId = 0, int $admit = 0): array {
  $raw = trim($raw);
  if ($raw === '') return ['ok' => false, 'level' => 'danger', 'msg' => 'Scan a ticket or type the ticket code first.'];
  if (preg_match('~^https?://~i', $raw))
    return ['ok' => false, 'level' => 'danger', 'msg' => 'That is an event QR code, not a ticket. Scan the participant’s ticket QR.'];
  $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));

  $r = db_row('SELECT r.id, r.user_id, r.status, r.payment_status, r.ticket_name, r.event_id, COALESCE(r.booking_ref, r.ticket_code) AS ref,
                      e.title, e.event_date, e.end_date, e.start_time, e.deleted_at, u.full_name
                 FROM registrations r
                 JOIN events e ON e.id = r.event_id
                 JOIN users  u ON u.id = r.user_id
                WHERE r.ticket_code = ?', [$code]);
  if (!$r) return ['ok' => false, 'level' => 'danger', 'msg' => 'Ticket not found. This code is not registered.'];
  if (!empty($r['deleted_at'])) return ['ok' => false, 'level' => 'danger', 'msg' => 'This event has been removed. The ticket is not valid.'];

  // Every approved seat of the same booking (same person, same event, same booking reference).
  $seats = db_all('SELECT r.id, a.checked_in_at, a.status AS att
                     FROM registrations r LEFT JOIN attendance a ON a.registration_id = r.id
                    WHERE r.event_id = ? AND r.user_id = ? AND COALESCE(r.booking_ref, r.ticket_code) = ? AND r.status = "Approved"
                    ORDER BY r.id', [(int)$r['event_id'], (int)$r['user_id'], $r['ref']]);
  $total = count($seats);
  $todo  = array_values(array_filter($seats, fn($x) => $x['checked_in_at'] === null));
  $in    = $total - count($todo);
  $who   = $r['full_name'] . ($total > 1 ? ' · ' . $total . ' seats' : '');
  $base  = ['who' => $who, 'event' => $r['title'], 'ticket' => (string)($r['ticket_name'] ?? ''), 'seats' => 0];

  if ($eventId && (int)$r['event_id'] !== $eventId)
    return $base + ['ok' => false, 'level' => 'danger', 'msg' => 'Wrong event. This ticket is for “' . $r['title'] . '”.'];
  if ($r['status'] !== 'Approved' || $total === 0)
    return $base + ['ok' => false, 'level' => 'warning', 'msg' => $r['full_name'] . ' is not approved yet (payment / approval pending).'];
  if (!ev_is_today($r))
    return $base + ['ok' => false, 'level' => 'warning', 'msg' => 'This ticket is for ' . ev_dates($r) . ', not today.'];
  if (!$todo) {
    $first = $seats[0]['checked_in_at'];
    return $base + ['ok' => false, 'level' => 'info', 'time' => date('g:i A', strtotime($first)), 'status' => $seats[0]['att'],
                    'msg' => ($total > 1 ? 'All ' . $total . ' seats were' : 'Already') . ' checked in at ' . date('g:i A', strtotime($first)) . '.'];
  }

  $n    = ($admit > 0) ? min($admit, count($todo)) : count($todo);   // seats to admit now
  $late = time() > strtotime(date('Y-m-d') . ' ' . $r['start_time']) + 15 * 60;   // more than 15 minutes after the start = Late
  $done = 0;
  try {
    foreach (array_slice($todo, 0, $n) as $x) {
      try { db_run('INSERT INTO attendance (registration_id, checked_in_at, status) VALUES (?, NOW(), ?)', [$x['id'], $late ? 'Late' : 'Present']); $done++; }
      catch (PDOException $ex) { if ($ex->getCode() !== '23000') throw $ex; }   // two scans at once: that seat is already in
    }
  } catch (PDOException $ex) {
    error_log($ex->getMessage());
    return $base + ['ok' => false, 'level' => 'danger', 'msg' => 'Database error. Please try again.'];
  }
  if ($done === 0) return $base + ['ok' => false, 'level' => 'info', 'msg' => 'Already checked in.'];
  $left = count($todo) - $done;
  $msg  = $r['full_name'] . ' checked in' . ($total > 1 ? ': ' . $done . ' of ' . $total . ' seats' : '') . ($late ? ' (late)' : '') . '.'
        . ($left > 0 ? ' ' . $left . ' seat(s) still to arrive. Scan again when they come.' : '');
  return ['seats' => $done] + $base + ['ok' => true, 'level' => $late ? 'warning' : 'success', 'status' => $late ? 'Late' : 'Present', 'time' => date('g:i A'), 'msg' => $msg];
}

/** Numbers + lists for the check-in screen. $eventId 0 = every event happening today. Numbers count SEATS; lists show one row per booking. */
function checkin_feed(int $eventId = 0): array {
  $w = ($eventId ? 'r.event_id = ?' : 'CURDATE() BETWEEN e.event_date AND COALESCE(e.end_date, e.event_date)') . ' AND e.deleted_at IS NULL';
  $p = $eventId ? [$eventId] : [];
  $from = 'FROM registrations r JOIN events e ON e.id = r.event_id JOIN users u ON u.id = r.user_id LEFT JOIN attendance a ON a.registration_id = r.id';
  $bk   = 'r.event_id, r.user_id, COALESCE(r.booking_ref, r.ticket_code)';

  $row = db_row("SELECT SUM(r.status = 'Approved') AS expected,
                        SUM(a.status = 'Present') AS present,
                        SUM(a.status = 'Late') AS late $from WHERE $w", $p) ?: [];
  $expected = (int)($row['expected'] ?? 0); $present = (int)($row['present'] ?? 0); $late = (int)($row['late'] ?? 0);

  $recent = array_map(fn($x) => [
      'name' => $x['full_name'], 'event' => $x['title'], 'code' => $x['ticket_code'], 'seats' => (int)$x['seats'],
      'time' => date('g:i A', strtotime($x['checked_in_at'])), 'status' => $x['status'],
    ], db_all("SELECT u.full_name, e.title, MIN(r.ticket_code) AS ticket_code, COUNT(*) AS seats, MAX(a.checked_in_at) AS checked_in_at, a.status $from
                WHERE $w AND a.id IS NOT NULL GROUP BY $bk, a.status, DATE_FORMAT(a.checked_in_at, '%Y-%m-%d %H:%i'), u.full_name, e.title
                ORDER BY checked_in_at DESC LIMIT 12", $p));
  $waiting = array_map(fn($x) => ['seats' => (int)$x['seats']] + $x,
    db_all("SELECT u.full_name AS name, e.title AS event, MIN(r.ticket_code) AS code, COUNT(*) AS seats, COALESCE(MIN(r.ticket_name),'') AS ticket $from
             WHERE $w AND r.status = 'Approved' AND a.id IS NULL GROUP BY $bk, u.full_name, e.title ORDER BY u.full_name LIMIT 300", $p));
  return ['expected' => $expected, 'present' => $present, 'late' => $late,
          'in' => $present + $late, 'left' => max(0, $expected - $present - $late),
          'recent' => $recent, 'waiting' => $waiting];
}

/** Full web address of an event's public page (this is what the event QR code contains). */
function event_url(int $id): string {
  $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $dir    = APP_URL;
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

/** The left-hand intro panel shared by the sign-in and register pages (so both look the same). */
function auth_hero(): void { ?>
<section class="auth-hero" aria-labelledby="heroTitle">
  <div class="auth-hero-brand"><div class="logo-icon"><?= logo_svg() ?></div><span>EvenzA</span></div>
  <h2 id="heroTitle">Event registration &amp; attendance, made simple.</h2>
  <p class="auth-hero-lead">EvenzA is an all-in-one platform for discovering events, booking your seat and checking in with a QR ticket. Organisers use it to run events and track attendance; participants use it to join, attend and earn certificates.</p>
  <ul class="auth-hero-list">
    <li><i class="bi bi-calendar-check"></i><div><b>Find &amp; register</b><span>Browse upcoming events and book seats in a few clicks.</span></div></li>
    <li><i class="bi bi-qr-code-scan"></i><div><b>QR tickets &amp; fast check-in</b><span>Every seat gets its own QR code, scanned at the door.</span></div></li>
    <li><i class="bi bi-award"></i><div><b>Certificates</b><span>Attend an event and download your certificate afterwards.</span></div></li>
    <li><i class="bi bi-bar-chart-line"></i><div><b>Reports for organisers</b><span>Live registrations, attendance rates and exportable reports.</span></div></li>
  </ul>
</section>
<?php }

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
<base href="<?= e(APP_URL) ?>/">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> – EvenzA</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
</head>
<?php }

/** Footer shared by EVERY page: "© 2026 EvenzA. All rights reserved." */
function render_footer(): void { ?>
<script src="assets/js/scroll-list.js" defer></script>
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
/** Receipt number as shown to people: older records stored a "SIM-" prefix, which is hidden. */
function receipt_no(?string $ref): string { return preg_replace('/^SIM-/i', '', (string)$ref); }
/** Avatar for ANY user (e.g. admin lists): their uploaded photo if there is one, otherwise initials. */
function avatar_for(string $name, ?string $pic, string $cls = 'avatar', string $style = ''): string {
  $st = $style !== '' ? ' style="' . e($style) . '"' : '';
  $ini = e(initials($name));
  if ($pic) return '<div class="' . e($cls) . ' has-img"' . $st . '><img src="' . e($pic) . '" alt="" loading="lazy" onerror="this.remove();this.parentNode&&(this.parentNode.textContent=\'' . $ini . '\')"></div>';
  return '<div class="' . e($cls) . '"' . $st . '>' . $ini . '</div>';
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
/** The left-hand navigation for a role, with $active (a file name such as 'participant/browse_events.php') highlighted. */
function role_menu(string $role, string $active = ''): array {
  $items = $role === 'Administrator'
    ? [['Dashboard','bi-grid','admin/dashboard.php'],['Events','bi-calendar3','admin/events.php'],['Participants','bi-people','admin/participants.php'],
       ['Student letters','bi-mortarboard','admin/student_letters.php'],['Check-in','bi-upc-scan','admin/checkin.php'],['Events Summary','bi-calendar-event','admin/summary.php'],
       ['Event reports','bi-file-earmark-spreadsheet','admin/reports.php'],['Certificates','bi-award','admin/certificates.php'],['My Profile','bi-person','profile.php']]
    : [['Dashboard','bi-grid','participant/dashboard.php'],['Browse Events','bi-calendar3','participant/browse_events.php'],['My Tickets','bi-ticket-perforated','participant/my_tickets.php'],
       ['Certificates','bi-award','participant/certificates.php'],['My Profile','bi-person','profile.php']];
  foreach ($items as &$i) if ($i[2] === $active) $i[3] = true;
  return $items;
}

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
    <form method="post" action="auth/logout.php" class="ms-auto m-0">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-sm p-0 border-0 text-secondary" title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right fs-5"></i></button>
    </form>
  </div>
</aside>
<?php }