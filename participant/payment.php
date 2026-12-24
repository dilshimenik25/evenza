<?php
// DEMO-ONLY checkout. The card form is validated and then thrown away: card details are NEVER stored, logged or e-mailed.
require __DIR__ . '/../includes/auth.php';
require_role(['Participant']);
$uid = (int) $_SESSION['user']['id'];

function luhn_ok(string $n): bool {
    $sum = 0;
    $alt = false;
    for ($i = strlen($n) - 1; $i >= 0; $i--) {
        $d = (int) $n[$i];
        if ($alt) {
            $d *= 2;
            if ($d > 9) {
                $d -= 9;
            }
        }
        $sum += $d;
        $alt = !$alt;
    }
    return $sum % 10 === 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = strtoupper(trim($_POST['ticket_code'] ?? ''));
    $back = 'participant/payment.php?code=' . rawurlencode($code);
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Please try again.');
        redirect($back);
    }
    $r = db_row(
        'SELECT r.id, r.ticket_code, COALESCE(r.booking_ref, r.ticket_code) AS ref, r.payment_status, r.waiver_status, e.title
                 FROM registrations r JOIN events e ON e.id = r.event_id
                WHERE r.ticket_code = ? AND r.user_id = ? AND e.deleted_at IS NULL',
        [$code, $uid],
    );
    if (!$r) {
        flash('danger', 'Registration not found.');
        redirect('participant/payment.php');
    }
    if ($r['waiver_status'] === 'Pending') {
        flash('info', 'Your school-student request is still waiting for admin approval.');
        redirect('participant/my_tickets.php');
    }
    // One payment covers every unpaid seat that was booked together (same booking_ref).
    $agg = db_row(
        'SELECT COUNT(*) AS seats, COALESCE(SUM(amount_due),0) AS total FROM registrations
                  WHERE user_id = ? AND COALESCE(booking_ref, ticket_code) = ? AND payment_status <> "Paid" AND waiver_status <> "Pending"',
        [$uid, $r['ref']],
    );
    if (!$agg || (int) $agg['seats'] === 0) {
        flash('info', 'This booking is already paid.');
        redirect('participant/my_tickets.php');
    }

    // ---- validate the (fake) card form; nothing below is saved ----
    $holder = trim($_POST['holder'] ?? '');
    $num = preg_replace('/\D/', '', $_POST['card'] ?? '');
    $exp = trim($_POST['expiry'] ?? '');
    $cvv = preg_replace('/\D/', '', $_POST['cvv'] ?? '');
    $err = '';
    if (mb_strlen($holder) < 2) {
        $err = 'Enter the name on the card.';
    } elseif (strlen($num) < 13 || strlen($num) > 19 || !luhn_ok($num)) {
        $err = 'That card number is not valid. For the demo use 4242 4242 4242 4242.';
    } elseif (
        !preg_match('~^(0[1-9]|1[0-2])\s*/\s*(\d{2})$~', $exp, $m) ||
        (int) ('20' . $m[2] . $m[1]) < (int) date('Ym')
    ) {
        $err = 'Enter a valid expiry date (MM/YY) in the future.';
    } elseif (!preg_match('/^\d{3,4}$/', $cvv)) {
        $err = 'Enter the 3 or 4 digit security code.';
    }
    if ($err) {
        flash('danger', $err);
        redirect($back);
    }

    $ref = strtoupper(bin2hex(random_bytes(5)));
    db_run(
        'UPDATE registrations SET payment_status="Paid", status="Approved", payment_reference=?, payment_amount=amount_due
           WHERE user_id=? AND COALESCE(booking_ref, ticket_code)=? AND payment_status<>"Paid" AND waiver_status<>"Pending"',
        [$ref, $uid, $r['ref']],
    );
    $user = db_row('SELECT email, full_name FROM users WHERE id = ?', [$uid]);
    $body = "Hi {$user['full_name']},\n\nYour simulated payment is complete and your registration is confirmed ({$agg['seats']} seat(s)).\nEvent: {$r['title']}\nRegistration code: {$r['ticket_code']}\nReceipt number: {$ref}\n\nThis is a university-project simulation; no real payment was taken.\n\nEvenzA";
    @mail($user['email'], 'EvenzA registration confirmed: ' . $r['title'], $body, "From: no-reply@evenza.local\r\n");
    redirect('participant/payment.php?receipt=' . rawurlencode($ref));
}

// Receipt page shown right after a successful payment.
$receiptRef = trim($_GET['receipt'] ?? '');
$receipt = null;
if ($receiptRef !== '') {
    $receipt = db_row(
        'SELECT e.title, e.event_date, e.end_date, e.venue, r.ticket_name, r.payment_reference, COUNT(*) AS seats, COALESCE(SUM(r.payment_amount),0) AS paid
                       FROM registrations r JOIN events e ON e.id = r.event_id
                      WHERE r.user_id = ? AND r.payment_reference = ? GROUP BY e.id, r.ticket_name, r.payment_reference',
        [$uid, $receiptRef],
    );
}
$selectedCode = strtoupper(trim($_GET['code'] ?? ''));
$sel =
    $selectedCode === ''
        ? null
        : db_row(
            'SELECT r.ticket_code, COALESCE(r.booking_ref, r.ticket_code) AS ref, r.ticket_name, r.payment_status, e.title, e.event_date, e.venue
                                               FROM registrations r JOIN events e ON e.id = r.event_id
                                              WHERE r.ticket_code = ? AND r.user_id = ? AND e.deleted_at IS NULL',
            [$selectedCode, $uid],
        );
$seats = 0;
$total = 0.0;
if ($sel) {
    $agg = db_row(
        'SELECT COUNT(*) AS seats, COALESCE(SUM(amount_due),0) AS total FROM registrations
                  WHERE user_id = ? AND COALESCE(booking_ref, ticket_code) = ? AND payment_status <> "Paid" AND waiver_status <> "Pending"',
        [$uid, $sel['ref']],
    );
    $seats = (int) ($agg['seats'] ?? 0);
    $total = (float) ($agg['total'] ?? 0);
}
$unpaid = db_all(
    'SELECT MIN(r.ticket_code) AS ticket_code, r.ticket_name, COUNT(*) AS seats, SUM(r.amount_due) AS amount_due, e.title, e.event_date
                    FROM registrations r JOIN events e ON e.id = r.event_id
                   WHERE r.user_id = ? AND r.payment_status <> "Paid" AND r.waiver_status <> "Pending" AND COALESCE(e.end_date, e.event_date) >= CURDATE() AND e.deleted_at IS NULL
                   GROUP BY COALESCE(r.booking_ref, r.ticket_code), r.ticket_name, e.title, e.event_date
                   ORDER BY e.event_date',
    [$uid],
);
$user = $_SESSION['user'];
$pageTitle = 'Payment';
$layout = 'app';
$topbarLabel = 'Participant area';
$topbarTitle = 'Payment';
$activeMenu = 'participant/my_tickets.php';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($receipt): ?>
    <div class="cardx receipt">
        <div class="tick"><i class="bi bi-check-lg"></i></div>
        <h1 class="h3 fw-bold mb-1">Payment successful</h1>
        <p class="sub mb-0">Your registration is confirmed. Your QR ticket is ready in My Tickets.</p>
        <div class="rows">
            <div>
                <span>Receipt number</span><span class="code"><?= e(receipt_no($receipt['payment_reference'])) ?></span>
            </div>
            <div><span>Event</span><span><?= e($receipt['title']) ?></span></div>
            <div><span>Date</span><span><?= e(ev_dates($receipt)) ?></span></div>
            <div><span>Venue</span><span><?= e($receipt['venue']) ?></span></div>
            <div>
                <span>Ticket</span><span><?= (int) $receipt['seats'] ?> × <?= e($receipt['ticket_name'] ?: 'General ticket') ?></span>
            </div>
            <div>
                <span>Amount paid</span><span><?= (float) $receipt['paid'] > 0 ? e(fmt_lkr($receipt['paid'])) : 'Free' ?></span>
            </div>
            <div><span>Payment method</span><span>Demo card (simulated)</span></div>
        </div>
        <div class="d-flex gap-2 justify-content-center flex-wrap">
            <a class="btn btn-evenza" href="participant/my_tickets.php">
                <i class="bi bi-qr-code me-1"></i>View my QR ticket
            </a>
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                <i class="bi bi-printer me-1"></i>Print receipt
            </button>
            <a class="btn btn-outline-secondary" href="participant/browse_events.php">Browse more events</a>
        </div>
    </div>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit();
    endif; ?>
    <div class="page-head">
        <div class="ph-text">
            <h1>Payment</h1>
            <p>Secure checkout for your booking. This is a demo: use the test card below, no real money is taken.</p>
        </div>
    </div>
    <div class="pay-steps">
        <div class="s"><b><i class="bi bi-check2"></i></b>Choose seats</div>
        <div class="bar"></div>
        <div class="s on"><b>2</b>Payment</div>
        <div class="bar"></div>
        <div class="s"><b>3</b>Get QR ticket</div>
    </div>
    <?php if ($sel && $seats > 0):
    $amt = $total > 0 ? 'LKR ' . number_format($total, 2) : 'Free'; ?>
    <div class="row g-4" style="max-width:980px">
        <div class="col-lg-7">
            <div class="cardx">
                <h2 class="h5 fw-bold mb-3"><i class="bi bi-credit-card me-2"></i>Card details</h2>
                <div class="vcard" aria-hidden="true">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="chip"></div>
                        <i class="bi bi-wifi fs-4" style="transform:rotate(90deg)"></i>
                    </div>
                    <div class="num" id="pvNum">•••• •••• •••• ••••</div>
                    <div class="row2">
                        <div>Card holder<b id="pvName">YOUR NAME</b></div>
                        <div class="text-end">Expires<b id="pvExp">MM/YY</b></div>
                    </div>
                </div>
                <form method="post" autocomplete="off" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="ticket_code" value="<?= e($sel['ticket_code']) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="holder">Name on card</label>
                        <input class="form-control" id="holder" name="holder" maxlength="60" placeholder="e.g. Kasun Perera" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="card">Card number</label>
                        <input class="form-control code" id="card" name="card" inputmode="numeric" maxlength="23" placeholder="4242 4242 4242 4242" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="expiry">Expiry (MM/YY)</label>
                            <input class="form-control" id="expiry" name="expiry" inputmode="numeric" maxlength="5" placeholder="12/28" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="cvv">Security code (CVV)</label>
                            <input class="form-control" id="cvv" name="cvv" inputmode="numeric" maxlength="4" placeholder="123" type="password" required>
                        </div>
                    </div>
                    <button class="btn btn-evenza btn-lg w-100" type="submit">
                        <i class="bi bi-lock-fill"></i>Pay
                        <?= e($amt) ?>
                        securely
                    </button>
                    <div class="secure-note mt-3">
                        <i class="bi bi-shield-check fs-5"></i>
                        <div>
                            <b>Demo payment.</b>
                            Test card:
                            <span class="code">4242 4242 4242 4242</span>, any future date, any 3 digits. Card details are never saved.
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="cardx">
                <h2 class="h5 fw-bold mb-3">Order summary</h2>
                <div class="fw-semibold"><?= e($sel['title']) ?></div>
                <div class="sub"><?= date('D, M j, Y', strtotime($sel['event_date'])) ?> · <?= e($sel['venue']) ?></div>
                <hr>
                <div class="d-flex justify-content-between">
                    <span><?= (int) $seats ?> × <?= e($sel['ticket_name'] ?: 'General ticket') ?></span><span><?= e($amt) ?></span>
                </div>
                <div class="pay-total"><span>Total</span><span><?= e($amt) ?></span></div>
                <div class="sub mt-3">Registration code <span class="code"><?= e($sel['ticket_code']) ?></span></div>
                <a class="btn-mini mt-3 d-inline-block" href="participant/my_tickets.php">Back to My Tickets</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="cardx" style="max-width:760px">
        <h2 class="h5 fw-bold mb-3">Registrations waiting for payment</h2>
        <?php if (!$unpaid): ?>
            <div class="sub">Nothing to pay right now. <a href="participant/my_tickets.php">Go to My Tickets</a></div>
        <?php endif; ?>
        <?php foreach ($unpaid as $u):
        $a = (float) $u['amount_due'] > 0 ? 'LKR ' . number_format((float) $u['amount_due'], 2) : 'Free'; ?>
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
            <div>
                <div class="fw-semibold"><?= e($u['title']) ?></div>
                <div class="sub">
                    <?= date('M j, Y', strtotime($u['event_date'])) ?>
                    ·
                    <?= (int) $u['seats'] ?>
                    ×
                    <?= e($u['ticket_name'] ?: 'General ticket') ?>
                    ·
                    <?= e($a) ?>
                </div>
            </div>
            <a class="btn btn-evenza btn-sm" href="participant/payment.php?code=<?= rawurlencode($u['ticket_code']) ?>">
                Pay
            </a>
        </div>
<?php
endforeach; ?>
</div>
<?php
endif; ?>
<?php
$pageScripts = $sel && $seats > 0 ? ['assets/js/payment.js'] : [];
require __DIR__ . '/../includes/footer.php';
