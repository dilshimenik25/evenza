<?php
require __DIR__ . '/../includes/auth.php';
require_role(['Participant']);
$user = $_SESSION['user'];
$uid = (int) $user['id'];

/* Cancel a registration (only before the event, and only if it is not paid) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Please try again.');
        redirect('participant/my_tickets.php');
    }
    if (($_POST['action'] ?? '') === 'cancel') {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $files = db_all(
            'SELECT r.waiver_file FROM registrations r JOIN events e ON e.id=r.event_id
                      WHERE r.event_id=? AND r.user_id=? AND e.event_date>CURDATE() AND r.payment_status<>"Paid" AND r.waiver_file IS NOT NULL',
            [$eventId, $uid],
        );
        $n = db_run(
            'DELETE r FROM registrations r JOIN events e ON e.id=r.event_id
                  WHERE r.event_id=? AND r.user_id=? AND e.event_date>CURDATE() AND r.payment_status<>"Paid"',
            [$eventId, $uid],
        );
        if ($n) {
            foreach ($files as $f) {
                $p = APP_DIR . '/uploads/letters/' . basename((string) $f['waiver_file']);
                if (is_file($p)) {
                    @unlink($p);
                }
            };
        }
        flash(
            $n ? 'success' : 'warning',
            $n
                ? 'Registration cancelled.'
                : 'This registration cannot be cancelled. Paid registrations must be handled by the organiser.',
        );
    }
    redirect('participant/my_tickets.php');
}

$tickets = db_all(
    'SELECT r.id, r.ticket_code, r.guest_name, r.booking_ref, r.waiver_status, r.waiver_note, r.ticket_name, r.amount_due, r.status, r.payment_status, r.payment_reference,
                          r.certificate_issued_at, e.id AS event_id, e.title, e.venue, e.event_date, e.end_date, e.start_time, e.end_time,
                          a.status AS attended
                     FROM registrations r
                     JOIN events e ON e.id = r.event_id
                     LEFT JOIN attendance a ON a.registration_id = r.id
                    WHERE r.user_id = ? AND e.deleted_at IS NULL
                    ORDER BY r.registered_at DESC, r.id DESC',
    [$uid],
);

$pageTitle = 'My Tickets';
$layout = 'app';
$topbarLabel = 'Participant area';
$topbarTitle = 'Your registrations';
$topbarLink = ['participant/browse_events.php', 'bi-plus-lg', 'Browse Events'];
require __DIR__ . '/../includes/header.php';
?>
<section class="pg-hero">
    <div>
        <div class="pg-kicker"><i class="bi bi-ticket-perforated me-1"></i>Your bookings</div>
        <h1>My Tickets</h1>
        <p>
            Your registrations, QR tickets, payments and certificates in one place. The newest booking is shown first.
        </p>
    </div>
    <i class="bi bi-qr-code pg-art"></i>
</section>
<?php if (!$tickets): ?>
    <div class="cardx text-center py-5">
        <i class="bi bi-ticket-perforated fs-1"></i>
        <div class="fw-semibold mt-2">No tickets yet</div>
        <div class="sub mb-3">Browse events and register to see your tickets here.</div>
        <a class="btn btn-evenza btn-sm" href="participant/browse_events.php">Browse Events</a>
    </div>
<?php endif; ?>
<div class="tk-list">
    <?php
    // ONE card + ONE QR per booking: all seats booked together share a single QR ticket.
    $groups = [];
    foreach ($tickets as $row) {
        $k = $row['event_id'] . '|' . ($row['booking_ref'] ?: $row['ticket_code']);
        if (!isset($groups[$k])) {
            $row['seats'] = 0;
            $row['names'] = [];
            $row['att_n'] = 0;
            $row['sum'] = 0.0;
            $row['paid_n'] = 0;
            $row['unpaid_code'] = null;
            $groups[$k] = $row;
        }
        $g = &$groups[$k];
        $g['seats']++;
        $g['sum'] += (float) $row['amount_due'];
        $g['names'][(int) $row['id']] = seat_name($row['guest_name'], (string) ($user['name'] ?? ''));
        if ($row['attended']) {
            $g['att_n']++;
        }
        if (($row['payment_status'] ?? 'Unpaid') === 'Paid') {
            $g['paid_n']++;
        } elseif ($g['unpaid_code'] === null) {
            $g['unpaid_code'] = $row['ticket_code'];
        }
        if ((int) $row['id'] < (int) $g['id']) {
            foreach (['id', 'ticket_code', 'guest_name'] as $f) {
                $g[$f] = $row[$f];
            }
        } // the first seat is the "lead" whose code is on the QR
        unset($g);
    }
    foreach ($groups as $t):

        $past = ev_is_past($t);
        $paid = $t['paid_n'] === $t['seats'];
        $multi = $t['seats'] > 1;
        $allIn = $t['att_n'] === $t['seats'];
        $showQr = $t['status'] === 'Approved' && !$past && !$allIn;
        $amount = $t['sum'] > 0 ? 'LKR ' . number_format($t['sum'], 2) : 'Free';
        ?>

    <article class="tk">
        <div class="tk-main">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <?php if ($allIn): ?>
                    <span class="pill <?= e($t['attended']) ?>">Attended · <?= e($t['attended']) ?></span>
                <?php elseif ($t['att_n'] > 0): ?>
                    <span class="pill Present"><?= (int) $t['att_n'] ?> of <?= (int) $t['seats'] ?> checked in</span>
                <?php elseif ($past): ?>
                    <span class="pill Completed">Event ended</span>
                <?php else: ?>
                    <span class="pill <?= e($t['status']) ?>"><?= e($t['status']) ?></span>
                <?php endif; ?>
                <?php $wv = $t['waiver_status'] ?? 'None'; ?>
                <?php if ($wv === 'Pending'): ?>
                    <span class="pill Pending">Letter under review</span>
                <?php elseif ($wv === 'Approved'): ?>
                    <span class="pill Approved">Fee waived · School student</span>
                <?php elseif ((float) $t['amount_due'] <= 0): ?>
                    <span class="pill Approved">Free event</span>
                <?php else: ?>
                    <span class="pill <?= $paid ? 'Approved' : 'Pending' ?>">
                        <?= $paid ? 'Paid' : 'Payment due' ?>
                    </span>
                <?php endif; ?>
                <?php if ($wv === 'Rejected'): ?>
                    <span class="pill Completed">Letter not accepted</span>
                <?php endif; ?>
                <?php if ($t['certificate_issued_at']): ?>
                    <span class="pill">Certificate ready</span>
                <?php endif; ?>
            </div>
            <h2 class="tk-title"><?= e($t['title']) ?></h2>
            <ul class="tk-meta">
                <li><i class="bi bi-calendar3"></i><?= e(ev_dates($t, true)) ?> · <?= e(ev_time($t)) ?></li>
                <li><i class="bi bi-geo-alt"></i><?= e($t['venue']) ?></li>
                <li>
                    <i class="bi bi-ticket-perforated"></i><?= e($t['ticket_name'] ?: 'General ticket') ?>
                    ·
                    <?= e($amount) ?>
                </li>
                <?php if ($multi): ?>
                    <li>
                        <i class="bi bi-people"></i><b><?= (int) $t['seats'] ?> seats</b>
                        · one QR ticket admits all
                        <?= (int) $t['seats'] ?>
                    </li>
                <?php endif; ?>
                <?php if ($multi):

                $nm = $t['names'];
                ksort($nm);
                ?>
                <li><i class="bi bi-person-lines-fill"></i><?= e(implode(', ', $nm)) ?></li>
                <?php
                endif; ?>
                <?php if ($wv === 'Rejected' && $t['waiver_note']): ?>
                    <li><i class="bi bi-info-circle"></i>Admin note: <?= e($t['waiver_note']) ?></li>
                <?php endif; ?>
                <?php if ($t['guest_name'] && !$multi): ?>
                    <li><i class="bi bi-person"></i><?= e($t['guest_name']) ?></li>
                <?php endif; ?>
                <?php if ($paid && $t['payment_reference']): ?>
                    <li><i class="bi bi-receipt"></i>Receipt <?= e(receipt_no($t['payment_reference'])) ?></li>
                <?php endif; ?>
            </ul>
            <div class="tk-actions">
                <?php if (!$paid && !$past && $wv !== 'Pending' && (float) $t['amount_due'] > 0): ?>
                    <a class="btn btn-evenza btn-sm" href="participant/payment.php?code=<?= rawurlencode($t['unpaid_code'] ?: $t['ticket_code']) ?>">
                        <i class="bi bi-credit-card me-1"></i>Pay now (whole booking)
                    </a>
                <?php endif; ?>
                <?php if ($t['certificate_issued_at']): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="certificate.php?code=<?= rawurlencode($t['ticket_code']) ?>">
                        <i class="bi bi-award me-1"></i>View certificate
                    </a>
                <?php endif; ?>
                <?php if (!$paid && $t['event_date'] > date('Y-m-d')): ?>
                    <form method="post" class="m-0" onsubmit="return confirm('Cancel all unpaid seats you booked for this event?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel"><input type="hidden" name="event_id" value="<?= (int) $t['event_id'] ?>">
                        <button class="btn btn-outline-danger btn-sm"><i class="bi bi-x-lg me-1"></i>Cancel</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <div class="tk-side">
            <?php if ($showQr): ?>
                <div class="tk-qr" data-code="<?= e($t['ticket_code']) ?>" title="Show this QR at the entrance"></div>
                <?php if ($multi): ?>
                    <div class="fw-semibold mt-2">
                        <i class="bi bi-people me-1"></i>Admits
                        <?= (int) $t['seats'] - (int) $t['att_n'] ?>
                        seat<?= (int) $t['seats'] - (int) $t['att_n'] === 1 ? '' : 's' ?>
                    </div>
                <?php endif; ?>
                <div class="sub mt-1">Show at entrance</div>
            <?php else: ?>
                <i class="bi bi-qr-code tk-noqr"></i>
                <div class="sub mt-1">
                    <?= $t['status'] !== 'Approved' ? ($wv === 'Pending' ? 'QR appears once your letter is approved' : 'QR appears once approved') : ($allIn ? 'Checked in' : 'Event ended') ?>
                </div>
            <?php endif; ?>
            <div class="code mt-1"><?= e($t['ticket_code']) ?></div>
        </div>
    </article>
    <?php
    endforeach;
    ?>
</div>
<?php
$pageScripts = ['https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js', 'assets/js/tickets.js'];
require __DIR__ . '/../includes/footer.php';
