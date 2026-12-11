<?php
// DEMO-ONLY checkout. The card form is validated and then thrown away: card details are NEVER stored, logged or e-mailed.
require __DIR__ . '/includes/auth.php'; require_role(['Participant']);
$uid = (int)$_SESSION['user']['id'];

function luhn_ok(string $n): bool {
  $sum = 0; $alt = false;
  for ($i = strlen($n) - 1; $i >= 0; $i--) { $d = (int)$n[$i]; if ($alt) { $d *= 2; if ($d > 9) $d -= 9; } $sum += $d; $alt = !$alt; }
  return $sum % 10 === 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $code = strtoupper(trim($_POST['ticket_code'] ?? ''));
  $back = 'payment.php?code=' . rawurlencode($code);
  if (!csrf_ok()) { flash('danger', 'Session expired. Please try again.'); redirect($back); }
  $r = db_row('SELECT r.id, r.ticket_code, COALESCE(r.booking_ref, r.ticket_code) AS ref, r.payment_status, r.waiver_status, e.title
                 FROM registrations r JOIN events e ON e.id = r.event_id
                WHERE r.ticket_code = ? AND r.user_id = ?', [$code, $uid]);
  if (!$r) { flash('danger', 'Registration not found.'); redirect('payment.php'); }
  if ($r['waiver_status'] === 'Pending') { flash('info', 'Your school-student request is still waiting for admin approval.'); redirect('my_tickets.php'); }
  // One payment covers every unpaid seat that was booked together (same booking_ref).
  $agg = db_row('SELECT COUNT(*) AS seats, COALESCE(SUM(amount_due),0) AS total FROM registrations
                  WHERE user_id = ? AND COALESCE(booking_ref, ticket_code) = ? AND payment_status <> "Paid" AND waiver_status <> "Pending"', [$uid, $r['ref']]);
  if (!$agg || (int)$agg['seats'] === 0) { flash('info', 'This booking is already paid.'); redirect('my_tickets.php'); }

  // ---- validate the (fake) card form; nothing below is saved ----
  $holder = trim($_POST['holder'] ?? '');
  $num    = preg_replace('/\D/', '', $_POST['card'] ?? '');
  $exp    = trim($_POST['expiry'] ?? '');
  $cvv    = preg_replace('/\D/', '', $_POST['cvv'] ?? '');
  $err = '';
  if (mb_strlen($holder) < 2)                         $err = 'Enter the name on the card.';
  elseif (strlen($num) < 13 || strlen($num) > 19 || !luhn_ok($num)) $err = 'That card number is not valid. For the demo use 4242 4242 4242 4242.';
  elseif (!preg_match('~^(0[1-9]|1[0-2])\s*/\s*(\d{2})$~', $exp, $m) || (int)('20' . $m[2] . $m[1]) < (int)date('Ym')) $err = 'Enter a valid expiry date (MM/YY) in the future.';
  elseif (!preg_match('/^\d{3,4}$/', $cvv))           $err = 'Enter the 3 or 4 digit security code.';
  if ($err) { flash('danger', $err); redirect($back); }

  $ref = 'SIM-' . strtoupper(bin2hex(random_bytes(5)));
  db_run('UPDATE registrations SET payment_status="Paid", status="Approved", payment_reference=?, payment_amount=amount_due
           WHERE user_id=? AND COALESCE(booking_ref, ticket_code)=? AND payment_status<>"Paid" AND waiver_status<>"Pending"', [$ref, $uid, $r['ref']]);
  $user = db_row('SELECT email, full_name FROM users WHERE id = ?', [$uid]);
  $body = "Hi {$user['full_name']},\n\nYour simulated payment is complete and your registration is confirmed ({$agg['seats']} seat(s)).\nEvent: {$r['title']}\nRegistration code: {$r['ticket_code']}\nReference: {$ref}\n\nThis is a university-project simulation; no real payment was taken.\n\nEvenzA";
  @mail($user['email'], 'EvenzA registration confirmed: ' . $r['title'], $body, "From: no-reply@evenza.local\r\n");
  flash('success', 'Payment successful. Your registration is confirmed. Receipt: ' . $ref);
  redirect('my_tickets.php');
}

$selectedCode = strtoupper(trim($_GET['code'] ?? ''));
$sel = $selectedCode === '' ? null : db_row('SELECT r.ticket_code, COALESCE(r.booking_ref, r.ticket_code) AS ref, r.ticket_name, r.payment_status, e.title, e.event_date, e.venue
                                               FROM registrations r JOIN events e ON e.id = r.event_id
                                              WHERE r.ticket_code = ? AND r.user_id = ?', [$selectedCode, $uid]);
$seats = 0; $total = 0.0;
if ($sel) {
  $agg = db_row('SELECT COUNT(*) AS seats, COALESCE(SUM(amount_due),0) AS total FROM registrations
                  WHERE user_id = ? AND COALESCE(booking_ref, ticket_code) = ? AND payment_status <> "Paid" AND waiver_status <> "Pending"', [$uid, $sel['ref']]);
  $seats = (int)($agg['seats'] ?? 0); $total = (float)($agg['total'] ?? 0);
}
$unpaid = db_all('SELECT MIN(r.ticket_code) AS ticket_code, r.ticket_name, COUNT(*) AS seats, SUM(r.amount_due) AS amount_due, e.title, e.event_date
                    FROM registrations r JOIN events e ON e.id = r.event_id
                   WHERE r.user_id = ? AND r.payment_status <> "Paid" AND r.waiver_status <> "Pending" AND e.event_date >= CURDATE()
                   GROUP BY COALESCE(r.booking_ref, r.ticket_code), r.ticket_name, e.title, e.event_date
                   ORDER BY e.event_date', [$uid]);
$user = $_SESSION['user'];
render_head('Payment'); ?>
<body>
<?php render_sidebar([['Dashboard','bi-grid','participant.php'],['Browse Events','bi-calendar3','browse_events.php'],['My Tickets','bi-ticket-perforated','my_tickets.php'],['Certificates','bi-award','certificates.php'],['My Profile','bi-person','profile.php']], $user); ?>
<div class="app-main">
<?php render_topbar('Participant area', 'Payment'); ?>
<main class="content">
<?= flash_render() ?>
<h1 class="h3 fw-bold mb-1">Payment</h1>
<p class="sub mb-4">Demo checkout only. Do not enter a real card. Nothing is stored and no money is taken.</p>

<?php if ($sel && $seats > 0): $amt = $total > 0 ? 'LKR ' . number_format($total, 2) : 'Free'; ?>
<div class="row g-4" style="max-width:980px">
  <div class="col-lg-7">
    <div class="cardx">
      <h2 class="h5 fw-bold mb-3"><i class="bi bi-credit-card me-2"></i>Card details</h2>
      <form method="post" autocomplete="off" novalidate><?= csrf_field() ?>
        <input type="hidden" name="ticket_code" value="<?= e($sel['ticket_code']) ?>">
        <div class="mb-3"><label class="form-label" for="holder">Name on card</label>
          <input class="form-control" id="holder" name="holder" maxlength="60" placeholder="e.g. Kasun Perera" required></div>
        <div class="mb-3"><label class="form-label" for="card">Card number</label>
          <input class="form-control code" id="card" name="card" inputmode="numeric" maxlength="23" placeholder="4242 4242 4242 4242" required></div>
        <div class="row g-3 mb-3">
          <div class="col-6"><label class="form-label" for="expiry">Expiry (MM/YY)</label>
            <input class="form-control" id="expiry" name="expiry" inputmode="numeric" maxlength="5" placeholder="12/28" required></div>
          <div class="col-6"><label class="form-label" for="cvv">Security code (CVV)</label>
            <input class="form-control" id="cvv" name="cvv" inputmode="numeric" maxlength="4" placeholder="123" type="password" required></div>
        </div>
        <button class="btn btn-evenza w-100" type="submit"><i class="bi bi-lock me-1"></i>Pay <?= e($amt) ?></button>
        <div class="sub mt-2 text-center">Demo card: 4242 4242 4242 4242, any future date, any 3 digits.</div>
      </form>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="cardx">
      <h2 class="h5 fw-bold mb-3">Order summary</h2>
      <div class="fw-semibold"><?= e($sel['title']) ?></div>
      <div class="sub"><?= date('D, M j, Y', strtotime($sel['event_date'])) ?> · <?= e($sel['venue']) ?></div>
      <hr>
      <div class="d-flex justify-content-between"><span><?= (int)$seats ?> × <?= e($sel['ticket_name'] ?: 'General ticket') ?></span><span><?= e($amt) ?></span></div>
      <div class="d-flex justify-content-between fw-bold mt-2"><span>Total</span><span><?= e($amt) ?></span></div>
      <div class="sub mt-3">Registration code <span class="code"><?= e($sel['ticket_code']) ?></span></div>
      <a class="btn-mini mt-3 d-inline-block" href="my_tickets.php"><i class="bi bi-arrow-left me-1"></i>Back to My Tickets</a>
    </div>
  </div>
</div>
<script>
// tidy typing only (spaces in the card number, slash in the expiry); nothing is sent anywhere else
document.getElementById('card').addEventListener('input',function(){this.value=this.value.replace(/\D/g,'').slice(0,19).replace(/(.{4})/g,'$1 ').trim();});
document.getElementById('expiry').addEventListener('input',function(){var v=this.value.replace(/\D/g,'').slice(0,4);this.value=v.length>2?v.slice(0,2)+'/'+v.slice(2):v;});
</script>
<?php else: ?>
<div class="cardx" style="max-width:760px">
  <h2 class="h5 fw-bold mb-3">Registrations waiting for payment</h2>
  <?php if (!$unpaid): ?><div class="sub">Nothing to pay right now. <a href="my_tickets.php">Go to My Tickets</a></div><?php endif; ?>
  <?php foreach ($unpaid as $u): $a = (float)$u['amount_due'] > 0 ? 'LKR ' . number_format((float)$u['amount_due'], 2) : 'Free'; ?>
    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
      <div><div class="fw-semibold"><?= e($u['title']) ?></div><div class="sub"><?= date('M j, Y', strtotime($u['event_date'])) ?> · <?= (int)$u['seats'] ?> × <?= e($u['ticket_name'] ?: 'General ticket') ?> · <?= e($a) ?></div></div>
      <a class="btn btn-evenza btn-sm" href="payment.php?code=<?= rawurlencode($u['ticket_code']) ?>">Pay</a>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
</main>
<?php render_footer(); ?>
</div>
</body></html>
