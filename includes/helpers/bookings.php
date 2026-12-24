<?php
// Seat bookings and school-student requests.

/* ===================== SCHOOL-STUDENT SEATS ===================== */
/** Biggest number of free seats one teacher / school can ask for in one request. */
const MAX_SCHOOL_SEATS = 50;

/** Has an admin already approved a school-student request of this user for this event? Then no further payment/booking is offered. */
function has_school_approval(int $eventId, int $uid): bool {
    return (int) db_val(
        'SELECT COUNT(*) FROM registrations WHERE event_id=? AND user_id=? AND waiver_status="Approved"',
        [$eventId, $uid],
    ) > 0;
}

/* ===================== MULTI-SEAT BOOKINGS ===================== */
/* One registration row = ONE seat (own QR + own check-in). Seats bought together share a booking_ref.
 School students can request ONE free seat by uploading a recommendation letter (waiver_status). */

/** What this user already holds for an event. */
function seat_booking_state(int $eventId, int $uid): array {
    $r =
        db_row(
            'SELECT COUNT(*) AS seats,
                      COALESCE(SUM(payment_status <> "Paid" AND waiver_status <> "Pending"),0) AS unpaid_seats,
                      COALESCE(SUM(IF(payment_status <> "Paid" AND waiver_status <> "Pending", amount_due, 0)),0) AS unpaid_amount,
                      COALESCE(SUM(waiver_status = "Pending"),0) AS waiver_pending
                 FROM registrations WHERE event_id = ? AND user_id = ?',
            [$eventId, $uid],
        ) ?:
        [];
    $code = db_val(
        'SELECT ticket_code FROM registrations WHERE event_id = ? AND user_id = ? AND payment_status <> "Paid" AND waiver_status <> "Pending" ORDER BY id LIMIT 1',
        [$eventId, $uid],
    );
    return [
        'seats' => (int) ($r['seats'] ?? 0),
        'unpaid_seats' => (int) ($r['unpaid_seats'] ?? 0),
        'unpaid_amount' => (float) ($r['unpaid_amount'] ?? 0),
        'unpaid_code' => (string) ($code ?: ''),
        'waiver_pending' => (int) ($r['waiver_pending'] ?? 0),
    ];
}

/** Save a school recommendation letter (PDF only, max 5 MB). Returns [relative path|null, error|null]. */
function store_letter(?array $f, int $uid): array {
    if (
        !$f ||
        empty($f['name']) ||
        ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        !is_uploaded_file($f['tmp_name'])
    ) {
        return [null, 'Please attach your school recommendation letter.'];
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        return [null, 'The letter must be 5 MB or smaller.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ok = ['application/pdf' => 'pdf'];
    if (!isset($ok[$mime]) || strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        return [null, 'Please upload the letter as a PDF file.'];
    }
    $dir = __DIR__ . '/../uploads/letters';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    $name = 'letter_' . $uid . '_' . bin2hex(random_bytes(6)) . '.' . $ok[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        return [null, 'Could not save the file. Please try again.'];
    }
    return ['uploads/letters/' . $name, null];
}

/** The booking card / status a signed-in participant sees on an event page (used by both views of event.php). */
function participant_action_html(array $ev, array $tickets, int $left, int $uid, bool $scan = false): string {
    $bk = seat_booking_state((int) $ev['id'], $uid);
    $allow = max(0, MAX_SEATS_PER_BOOKING - $bk['seats']);
    $schoolOk = has_school_approval((int) $ev['id'], $uid);
    $w = $scan ? ' w-100' : '';
    $view =
        '<a href="participant/my_tickets.php" class="btn btn-outline-secondary' .
        $w .
        '">You hold ' .
        $bk['seats'] .
        ' seat(s) · View tickets</a>';

    // School-student request already approved: the seats are free, so there is nothing more to pay or book for this event.
    if ($schoolOk) {
        return '<div class="book-note"><i class="bi bi-patch-check me-1"></i>Your <b>school-student request is approved</b>: your seats are free. No payment is needed for this event.</div>' .
            '<a href="participant/my_tickets.php" class="btn btn-outline-secondary' .
            $w .
            '">View my tickets (' .
            $bk['seats'] .
            ' seat' .
            ($bk['seats'] === 1 ? '' : 's') .
            ')</a>';
    }
    if ($bk['unpaid_seats']) {
        return '<a href="participant/payment.php?code=' .
            rawurlencode($bk['unpaid_code']) .
            '" class="btn btn-evenza' .
            $w .
            '">' .
            (int) $bk['unpaid_seats'] .
            ' seat(s) reserved · Pay ' .
            e(fmt_lkr($bk['unpaid_amount'])) .
            '</a>';
    }
    if ($bk['waiver_pending']) {
        return '<div class="book-note"><i class="bi bi-hourglass-split me-1"></i>Your school-student request for <b>' .
            (int) $bk['waiver_pending'] .
            ' seat(s)</b> is <b>waiting for admin approval</b>.</div>' .
            '<a href="participant/my_tickets.php" class="btn btn-outline-secondary' .
            $w .
            '">View request status</a>';
    }
    if ($left <= 0) {
        return $bk['seats'] ? $view : '<button class="btn btn-secondary' . $w . '" disabled>Fully booked</button>';
    }
    if ($allow <= 0) {
        return $view;
    }

    $max = min($allow, $left);
    $hasPaid = false;
    foreach ($tickets as $t) {
        if ((float) $t['price'] > 0) {
            $hasPaid = true;
        }
    }
    $canSchool = $hasPaid && !empty($ev['student_event']) && $bk['seats'] === 0; // only on events marked "for school students", paid tickets, first booking
    $first = $tickets ? (float) $tickets[0]['price'] : 0.0;

    ob_start();
    ?>
<form method="post" action="participant/browse_events.php" enctype="multipart/form-data" class="book-card" id="bookForm" data-holder="<?= e(
    $_SESSION['user']['name'] ?? '',
) ?>" data-max="<?= (int) $max ?>" data-school-max="<?= (int) min(MAX_SCHOOL_SEATS, $left) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="register"><input type="hidden" name="event_id" value="<?= (int) $ev[
      'id'
  ] ?>">
  <div class="book-title"><i class="bi bi-ticket-perforated me-2"></i><?= $bk['seats']
      ? 'Book more seats'
      : 'Book your seats' ?></div>

  <?php if (count($tickets) > 1): ?>
    <div class="book-lbl">Ticket type</div>
    <div class="ticket-pick mb-3">
      <?php foreach ($tickets as $i => $t): ?>
        <label class="ticket-opt"><input type="radio" name="ticket_id" value="<?= (int) $t['id'] ?>" data-price="<?= e(
    (string) (float) $t['price'],
) ?>" <?= $i === 0 ? 'checked' : '' ?>>
          <span><b><?= e($t['name']) ?></b><em><?= e(fmt_lkr($t['price'])) ?></em></span></label>
      <?php endforeach; ?>
    </div>
  <?php elseif ($tickets): ?>
    <input type="hidden" name="ticket_id" value="<?= (int) $tickets[0]['id'] ?>" data-price="<?= e((string) $first) ?>">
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
      <div class="sub mt-1">PDF only · max 5 MB · up to <?= (int) min(MAX_SCHOOL_SEATS, $left) ?> seats</div>
    </div>
  <?php endif; ?>

  <div class="book-row" id="seatRow">
    <div><div class="book-lbl mb-0">Seats</div><div class="sub">One QR ticket covers all your seats · max <span id="seatMax"><?= (int) $max ?></span></div></div>
    <div class="stepper">
      <button type="button" data-step="-1" aria-label="Fewer seats"><i class="bi bi-dash-lg"></i></button>
      <input type="text" name="quantity" value="1" readonly aria-label="Number of seats">
      <button type="button" data-step="1" aria-label="More seats"><i class="bi bi-plus-lg"></i></button>
    </div>
  </div>

  <div id="seatNames" class="seat-names" hidden></div>

  <div class="book-total"><span>Total</span><b id="bookTotal"><?= e(fmt_lkr($first)) ?></b></div>
  <button class="btn btn-evenza w-100 book-submit" type="submit"><i class="bi bi-check2-circle me-1"></i><span id="bookBtnText"><?= $scan
      ? 'Join this event'
      : 'Reserve seats' ?></span></button>
</form>
<?php
if ($bk['seats']): ?><div class="mt-2"><?= $view ?></div><?php endif;
return ob_get_clean();
}
