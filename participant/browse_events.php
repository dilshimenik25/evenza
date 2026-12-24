<?php
require __DIR__ . '/../includes/auth.php';
require_role(['Participant']);
$user = $_SESSION['user'];
$uid = (int) $user['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Please try again.');
        redirect('participant/browse_events.php');
    }
    $eventId = (int) ($_POST['event_id'] ?? 0);
    try {
        if (($_POST['action'] ?? '') === 'register') {
            $school = ($_POST['pay_method'] ?? 'pay') === 'school'; // school student asking for a free seat (needs a recommendation letter)
            // Paying customers: up to MAX_SEATS_PER_BOOKING. School request: the teacher chooses how many student seats (up to MAX_SCHOOL_SEATS).
            $qty = max(1, min($school ? MAX_SCHOOL_SEATS : MAX_SEATS_PER_BOOKING, (int) ($_POST['quantity'] ?? 1)));
            $pdo = db();
            $pdo->beginTransaction();
            $ev = db_row(
                'SELECT id,title,capacity,event_date,end_date,student_event FROM events WHERE id=? AND deleted_at IS NULL AND status="Published" FOR UPDATE',
                [$eventId],
            ); // row lock: two people cannot grab the same last seats
            if (!$ev || ev_is_past($ev)) {
                $pdo->rollBack();
                flash('danger', 'This event is not open for registration.');
            } else {
                $mine = (int) db_val('SELECT COUNT(*) FROM registrations WHERE event_id=? AND user_id=?', [
                    $eventId,
                    $uid,
                ]);
                $left =
                    (int) $ev['capacity'] -
                    (int) db_val('SELECT COUNT(*) FROM registrations WHERE event_id=?', [$eventId]);
                if (has_school_approval($eventId, $uid)) {
                    $pdo->rollBack();
                    flash(
                        'info',
                        'Your school-student request is already approved for this event. No payment or extra booking is needed.',
                    );
                    redirect('participant/my_tickets.php');
                } elseif (!$school && $mine + $qty > MAX_SEATS_PER_BOOKING) {
                    $pdo->rollBack();
                    flash(
                        'warning',
                        'You can hold at most ' .
                            MAX_SEATS_PER_BOOKING .
                            ' seats for one event (you already have ' .
                            $mine .
                            ').',
                    );
                    redirect('event.php?id=' . $eventId);
                } elseif ($left <= 0) {
                    $pdo->rollBack();
                    flash('warning', 'Sorry, this event is fully booked.');
                } elseif ($qty > $left) {
                    $pdo->rollBack();
                    flash('warning', 'Only ' . $left . ' seat(s) are left. Please choose fewer seats.');
                    redirect('event.php?id=' . $eventId);
                } else {
                    $tk = ticket_types($eventId);
                    $pick = null;
                    foreach ($tk as $t) {
                        if ((int) $t['id'] === (int) ($_POST['ticket_id'] ?? 0)) {
                            $pick = $t;
                        }
                    }
                    if (!$pick && count($tk) === 1) {
                        $pick = $tk[0];
                    }
                    if ($tk && !$pick) {
                        $pdo->rollBack();
                        flash('warning', 'Please choose a ticket type.');
                        redirect('event.php?id=' . $eventId);
                    }
                    if ($school && empty($ev['student_event'])) {
                        $pdo->rollBack();
                        flash('warning', 'This event is not open to school students.');
                        redirect('event.php?id=' . $eventId);
                    }
                    if ($school && (!$pick || (float) $pick['price'] <= 0)) {
                        $pdo->rollBack();
                        flash('warning', 'The school-student option is only for paid tickets.');
                        redirect('event.php?id=' . $eventId);
                    }
                    if ($school && $mine > 0) {
                        $pdo->rollBack();
                        flash('warning', 'The school-student option is only for your first booking of this event.');
                        redirect('event.php?id=' . $eventId);
                    }
                    // Seat 1 is the account holder. Every extra seat needs the name of the person who will attend: it is printed on that seat's certificate.
                    $seatNames = [];
                    $rawNames = array_values((array) ($_POST['seat_names'] ?? []));
                    for ($i = 2; $i <= $qty; $i++) {
                        $nm = trim(
                            (string) preg_replace(
                                '/[\x00-\x1F\x7F]/u',
                                '',
                                (string) preg_replace('/\s+/u', ' ', (string) ($rawNames[$i - 2] ?? '')),
                            ),
                        );
                        if ($nm === '' || (function_exists('mb_strlen') ? mb_strlen($nm) : strlen($nm)) > 100) {
                            $pdo->rollBack();
                            flash(
                                'warning',
                                $nm === ''
                                    ? 'Please enter the name of the person for seat ' . $i . '.'
                                    : 'The name for seat ' . $i . ' is too long (100 characters at most).',
                            );
                            redirect('event.php?id=' . $eventId);
                        }
                        $seatNames[$i] = $nm;
                    }
                    $letterPath = null;
                    if ($school) {
                        [$letterPath, $lerr] = store_letter($_FILES['letter'] ?? null, $uid);
                        if ($lerr) {
                            $pdo->rollBack();
                            flash('warning', $lerr);
                            redirect('event.php?id=' . $eventId);
                        }
                    }
                    // One row per seat: every seat gets its own QR ticket; all seats of this purchase share one booking_ref (paid together).
                    $ref = new_ticket_code();
                    $codes = [];
                    $isFree = !$school && (float) ($pick['price'] ?? 0) <= 0; // free event: no payment step, confirmed straight away
                    for ($i = 1; $i <= $qty; $i++) {
                        $code = new_ticket_code();
                        $codes[] = $code;
                        $g = $i > 1 ? $seatNames[$i] : null;
                        db_run(
                            'INSERT INTO registrations (event_id,user_id,status,payment_status,payment_reference,ticket_code,booking_ref,guest_name,ticket_name,amount_due,waiver_status,waiver_file) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                            [
                                $eventId,
                                $uid,
                                $isFree ? 'Approved' : 'Pending',
                                $isFree ? 'Paid' : 'Unpaid',
                                $isFree ? 'FREE-EVENT' : null,
                                $code,
                                $ref,
                                $g,
                                $pick['name'] ?? null,
                                $pick['price'] ?? 0,
                                $school ? 'Pending' : 'None',
                                $letterPath,
                            ],
                        );
                    }
                    $pdo->commit();
                    $person = db_row('SELECT full_name,email FROM users WHERE id=?', [$uid]);
                    if ($school) {
                        @mail(
                            $person['email'],
                            'Evenza school-student request received: ' . $ev['title'],
                            "Hi {$person['full_name']},\n\nWe received your recommendation letter for {$ev['title']} ({$qty} seat(s) requested). An admin will review it. If it is approved, your ticket is free and your QR will appear in My Tickets.\n\nEvenza",
                            "From: no-reply@evenza.local\r\n",
                        );
                        flash(
                            'success',
                            'Request sent for ' .
                                $qty .
                                ' seat(s). An admin will check your recommendation letter. If approved, the seats are free.',
                        );
                    } elseif ($isFree) {
                        @mail(
                            $person['email'],
                            'Evenza registration confirmed: ' . $ev['title'],
                            "Hi {$person['full_name']},\n\nYour registration for {$qty} seat(s) is confirmed. This is a free event, no payment is needed.\nEvent: {$ev['title']}\nTicket codes: " .
                                implode(', ', $codes) .
                                "\n\nEvenza",
                            "From: no-reply@evenza.local\r\n",
                        );
                        flash(
                            'success',
                            $qty . ' seat(s) confirmed. This event is free: your QR ticket is ready in My Tickets.',
                        );
                    } else {
                        @mail(
                            $person['email'],
                            'Evenza registration received: ' . $ev['title'],
                            "Hi {$person['full_name']},\n\nYour registration for {$qty} seat(s) was received. Complete the simulated payment from My Tickets.\nEvent: {$ev['title']}\nTicket codes: " .
                                implode(', ', $codes) .
                                "\n\nEvenza",
                            "From: no-reply@evenza.local\r\n",
                        );
                        flash(
                            'success',
                            $qty . ' seat(s) reserved. Continue to My Tickets to complete the simulated payment.',
                        );
                    }
                    redirect('participant/my_tickets.php');
                }
            }
        }
    } catch (PDOException $ex) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        if (!empty($letterPath)) {
            @unlink(APP_DIR . '/' . $letterPath);
        }
        error_log($ex->getMessage());
        flash(
            'danger',
            'Could not complete registration. Please check the database structure.' .
                (APP_DEBUG ? ' Details: ' . $ex->getMessage() : ''),
        );
    }
    redirect('participant/browse_events.php');
}
$events = db_all(
    'SELECT e.*,COUNT(r.id) AS taken, (SELECT COUNT(*) FROM registrations w WHERE w.event_id=e.id AND w.user_id=? AND w.waiver_status="Approved") AS school_ok, (SELECT COUNT(*) FROM event_tickets t WHERE t.event_id=e.id) AS tcount, (SELECT COUNT(*) FROM registrations m WHERE m.event_id=e.id AND m.user_id=?) AS my_seats FROM events e LEFT JOIN registrations r ON r.event_id=e.id WHERE COALESCE(e.end_date,e.event_date)>=CURDATE() AND e.deleted_at IS NULL AND e.status="Published" GROUP BY e.id ORDER BY e.event_date,e.start_time',
    [$uid, $uid],
);
$pageTitle = 'Browse Events';
$layout = 'app';
$topbarLabel = 'Participant area';
$topbarTitle = 'Discover your next event';
$topbarLink = ['participant/my_tickets.php', 'bi-ticket-perforated', 'My Tickets'];
require __DIR__ . '/../includes/header.php';
?>
<section class="pg-hero">
    <div>
        <div class="pg-kicker"><i class="bi bi-calendar3 me-1"></i>Discover</div>
        <h1>Browse Events</h1>
        <p>Explore upcoming events and register. Your registration will appear on the My Tickets page.</p>
    </div>
    <i class="bi bi-stars pg-art"></i>
</section>
<div class="row g-3">
    <?php if (!$events): ?>
        <div class="col-12">
            <div class="cardx text-center py-5">
                <i class="bi bi-calendar-x fs-1"></i>
                <h2 class="h5 mt-3">No upcoming events</h2>
                <div class="sub">Please check back later.</div>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach ($events as $ev): ?>
        <?php
        $left = max(0, (int) $ev['capacity'] - (int) $ev['taken']);
        $ts = strtotime($ev['event_date']);
        ?>
        <div class="col-md-6 col-xl-4">
            <div class="cardx ev-tile h-100 d-flex flex-column">
                <div class="d-flex align-items-start gap-3 mb-3">
                    <div class="datebox">
                        <small><?= strtoupper(date('M', $ts)) ?></small><span><?= date('d', $ts) ?></span>
                    </div>
                    <div class="flex-grow-1">
                        <span class="pill mb-2"><?= e($ev['category']) ?></span>
                        <h2 class="h5 fw-bold mb-1"><?= e($ev['title']) ?></h2>
                        <div class="sub"><i class="bi bi-geo-alt"></i> <?= e($ev['venue']) ?></div>
                    </div>
                </div>
                <p class="sub flex-grow-1">
                    <?= e(trim((string) ($ev['description'] ?? '')) !== '' ? $ev['description'] : 'Join this event and connect with other participants.') ?>
                </p>
                <div class="small mb-3">
                    <div><i class="bi bi-calendar3 me-2"></i><?= e(ev_dates($ev, true)) ?></div>
                    <div><i class="bi bi-clock me-2"></i><?= e(ev_time($ev)) ?></div>
                    <div><i class="bi bi-people me-2"></i><?= $left ?> seat(s) remaining</div>
                </div>
                <?php if ((int) $ev['school_ok'] > 0): ?>
                    <a class="btn btn-outline-secondary w-100 mt-auto" href="participant/my_tickets.php">
                        <i class="bi bi-patch-check me-1"></i>School seats approved (free) · View tickets
                    </a>
                <?php elseif ($ev['my_seats'] >= MAX_SEATS_PER_BOOKING): ?>
                    <a class="btn btn-outline-secondary w-100" href="participant/my_tickets.php">
                        You hold
                        <?= (int) $ev['my_seats'] ?>
                        seats · View tickets
                    </a>
                <?php elseif ($left === 0): ?>
                    <button class="btn btn-secondary w-100" disabled>Fully booked</button>
                <?php elseif ((int) $ev['tcount'] > 0 || $ev['my_seats'] > 0 || $left > 1): ?>
                    <a class="btn btn-evenza w-100 mt-auto" href="event.php?id=<?= (int) $ev['id'] ?>">
                        <?= $ev['my_seats'] > 0 ? 'You hold ' . (int) $ev['my_seats'] . ' seat(s) · Manage / book more' : 'Choose seats &amp; register' ?>
                    </a>
                <?php else: ?>
                    <form method="post" class="mt-auto">
                        <?= csrf_field() ?><input type="hidden" name="action" value="register"><input type="hidden" name="quantity" value="1"><input type="hidden" name="event_id" value="<?= (int) $ev['id'] ?>"><button class="btn btn-evenza w-100">Register for event</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
