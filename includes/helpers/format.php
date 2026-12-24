<?php
// Text, date, time and money formatting.

/** Escape text for safe output in HTML. */
function e($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function initials(string $name): string {
    $p = preg_split('/\s+/', trim($name));
    return strtoupper(substr($p[0], 0, 1) . (count($p) > 1 ? substr(end($p), 0, 1) : ''));
}

function greeting(): string {
    $h = (int) date('G');
    return $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
}

function fmt_time(string $t): string {
    return date('g:i A', strtotime($t));
}
/** Last day of an event row (a one-day event has no end_date). */
function ev_last_day(array $e): string {
    return (string) ($e['end_date'] ?? '' ?: $e['event_date']);
}
/** Number of days an event runs (1 for a normal event). */
function ev_days(array $e): int {
    return (int) round((strtotime(ev_last_day($e)) - strtotime($e['event_date'])) / 86400) + 1;
}
/** "13 March 2027" or "13 – 15 March 2027" or "30 Jan – 1 Feb 2027" (use $long for weekday + full month on one-day events). */
function ev_dates(array $e, bool $long = false): string {
    $a = strtotime($e['event_date']);
    $b = strtotime(ev_last_day($e));
    if ($a === $b) {
        return $long ? date('l, j F Y', $a) : date('j M Y', $a);
    }
    if (date('Y-m', $a) === date('Y-m', $b)) {
        return date('j', $a) . ' – ' . date('j M Y', $b);
    }
    if (date('Y', $a) === date('Y', $b)) {
        return date('j M', $a) . ' – ' . date('j M Y', $b);
    }
    return date('j M Y', $a) . ' – ' . date('j M Y', $b);
}
/** Daily time range of an event row, with "each day" for multi-day events. */
function ev_time(array $e): string {
    $t = fmt_range($e['start_time'], $e['end_time'] ?? null);
    return ev_days($e) > 1 ? $t . ' each day' : $t;
}
/** Is the event on today (today falls between the first and last day)? */
function ev_is_today(array $e): bool {
    $t = date('Y-m-d');
    return $e['event_date'] <= $t && ev_last_day($e) >= $t;
}
/** Has the event finished (its LAST day is before today)? */
function ev_is_past(array $e): bool {
    // Finished = its last day AND its end time have passed (an event on 17 Dec 10-11 AM is over from 11:00 AM that day).
    $end = ev_last_day($e) . ' ' . substr((string) ($e['end_time'] ?? '23:59:59'), 0, 8);
    if (strlen($end) === 16) {
        $end .= ':00';
    }
    return $end <= date('Y-m-d H:i:s');
}
/** SQL: the event (alias e) has finished, using the current date AND time. */
const SQL_EVENT_ENDED = "TIMESTAMP(COALESCE(e.end_date, e.event_date), COALESCE(e.end_time, '23:59:59')) <= NOW()";

/** "9:00 AM – 12:30 PM" (or "9:00 AM onwards" for an old event that has no end time). */
function fmt_range(string $start, ?string $end): string {
    return $end ? fmt_time($start) . ' – ' . fmt_time($end) : fmt_time($start) . ' onwards';
}

/** Money in LKR, e.g. "LKR 1,500.00". A price of 0 shows as "Free". */
function fmt_lkr($n): string {
    $n = (float) $n;
    return $n <= 0 ? 'Free' : 'LKR ' . number_format($n, 2);
}

/** Ticket types of an event: [['id'=>1,'name'=>'Early Bird','price'=>'17500.00'], ...]. Empty = free event. */
function ticket_types(int $eventId): array {
    return db_all('SELECT id,name,price FROM event_tickets WHERE event_id=? ORDER BY sort_order,id', [$eventId]);
}
/** Admin text "Name | price" (one per line) -> rows. Bad lines are ignored. */
function parse_tickets(string $txt): array {
    $out = [];
    foreach (preg_split('/\R/', $txt) as $line) {
        $parts = explode('|', $line);
        if (count($parts) < 2) {
            continue;
        }
        $name = trim($parts[0]);
        $price = (float) str_replace([',', 'LKR', 'Rs.', 'Rs'], '', trim($parts[1]));
        if ($name !== '' && $price >= 0 && count($out) < 8) {
            $out[] = [mb_substr($name, 0, 80), $price];
        }
    }
    return $out;
}
function tickets_to_text(array $t): string {
    return implode(
        "\n",
        array_map(
            fn($r) => $r['name'] . ' | ' . rtrim(rtrim(number_format((float) $r['price'], 2, '.', ''), '0'), '.'),
            $t,
        ),
    );
}
/** Short price text for headers: Free / LKR 17,500.00 / From LKR 17,500.00 */
function price_label(array $t): string {
    if (!$t) {
        return 'Free';
    }
    $min = min(array_map(fn($r) => (float) $r['price'], $t));
    return (count($t) > 1 ? 'From ' : '') . fmt_lkr($min);
}

/** Safe multi-line text for event descriptions (escapes HTML, keeps line breaks). */
function format_description(string $t): string {
    $t = trim($t);
    return $t === ''
        ? '<span class="text-muted">The organizer has not added a description for this event yet.</span>'
        : nl2br(e($t), false);
}

/** Redirect to a page given relative to the project root, e.g. redirect('admin/events.php'). */
function redirect(string $url): void {
    if (!preg_match('#^([a-z][a-z0-9+.-]*:|/)#i', $url)) {
        $url = APP_URL . '/' . $url;
    }
    header('Location: ' . $url);
    exit();
}

/** One-time messages shown after a redirect (needs the session to be started). */
function flash(string $type, string $msg): void {
    $_SESSION['flash'][] = [$type, $msg];
}
function flash_render(): string {
    $icons = [
        'success' => 'bi-check-circle-fill',
        'danger' => 'bi-exclamation-octagon-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'info' => 'bi-info-circle-fill',
    ];
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        $t = isset($icons[$type]) ? $type : 'info';
        $out .=
            '<div class="flash flash-' .
            $t .
            '" role="alert"><i class="bi ' .
            $icons[$t] .
            ' flash-ico"></i>' .
            '<div class="flash-msg">' .
            e($msg) .
            '</div>' .
            '<button type="button" class="flash-x" aria-label="Close" onclick="this.parentNode.remove()"><i class="bi bi-x-lg"></i></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

/** Only allow "event.php?id=N" as a post-login destination (prevents open redirects). */
function safe_next(?string $n): string {
    return preg_match('/^event\.php\?(scan=1&)?id=\d+(&scan=1)?$/', (string) $n) ? $n : '';
}

/** E-signature for a certificate (used by e-mails, the certificate and verify.php). */
/** Name printed for one seat: the name typed for a guest seat, otherwise the account holder's name.
 *  (Older bookings stored the placeholder "Seat 2 of 4" in guest_name, which counts as no name.) */
function seat_name(?string $guest, ?string $account): string {
    $account = (string) $account;
    $guest = trim((string) $guest);
    return $guest === '' || preg_match('/^Seat \d+ of \d+$/i', $guest) ? $account : $guest;
}

function cert_sig(string $code, string $issued): string {
    return strtoupper(substr(hash_hmac('sha256', $code . '|' . $issued, CERT_SECRET), 0, 16));
}

/** 10-character ticket code (this is what the ticket QR code contains). */
function new_ticket_code(): string {
    return strtoupper(bin2hex(random_bytes(5)));
}

/* ===================== PHONE NUMBERS (always exactly 10 digits) ===================== */

/** Keep digits only: "077-123 4567" -> "0771234567". */
function normalize_phone(string $raw): string {
    return preg_replace('/\D+/', '', $raw);
}

/** Error text if the phone is not exactly 10 digits, otherwise null. Use normalize_phone() before saving. */
function phone_error(string $raw): ?string {
    $d = normalize_phone($raw);
    if ($d === '') {
        return 'Enter your phone number (10 digits).';
    }
    if (strlen($d) !== 10) {
        return 'Phone number must be exactly 10 digits (for example 0771234567).';
    }
    return null;
}
