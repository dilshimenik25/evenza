<?php
// Printable certificate. Allowed for: the participant who owns it, or an Administrator.
require __DIR__ . '/includes/auth.php';
require_login();
$me = $_SESSION['user'];

$code = strtoupper(trim($_GET['code'] ?? ''));
// DB QUERY: a certificate exists only if the person attended AND the admin issued it.
$c = db_row(
    'SELECT r.ticket_code, r.user_id, r.guest_name, r.certificate_issued_at,
          u.full_name, e.title, e.event_date, e.end_date, e.venue
     FROM registrations r
     JOIN users u      ON u.id = r.user_id
     JOIN events e     ON e.id = r.event_id
     JOIN attendance a ON a.registration_id = r.id
    WHERE r.ticket_code = ? AND r.certificate_issued_at IS NOT NULL',
    [$code],
);

if (!$c || ($me['role'] !== 'Administrator' && (int) $c['user_id'] !== (int) $me['id'])) {
    http_response_code(404);
    flash('warning', 'Certificate not found.');
    redirect(home_for_role($me['role']));
}
$back = home_for_role($me['role']);
$holder = seat_name($c['guest_name'], $c['full_name']); // the name typed for this seat, not always the account holder
$pageTitle = 'Certificate – ' . $holder;
$layout = 'plain';
$bodyClass = 'cert-page';
$hideFooter = true;
require __DIR__ . '/includes/header.php';
?>
<div class="cert-actions">
    <a href="<?= e($back) ?>" class="btn-ghost">Back</a>
    <button type="button" class="btn btn-evenza" onclick="window.print()">
        <i class="bi bi-printer"></i>Print / Save as PDF
    </button>
</div>
<div class="cert">
    <div class="cert-inner">
        <img src="assets/images/logo.png" class="logo-mark" alt="EvenzA">
        <div class="cert-brand">EVENZA · EVENT &amp; ATTENDANCE</div>
        <h1 class="cert-title">Certificate of Participation</h1>
        <div class="cert-orn"><i class="bi bi-stars"></i></div>
        <p class="cert-small">This certificate is proudly presented to</p>
        <div class="cert-name"><?= e($holder) ?></div>
        <p class="cert-text mt-2">for attending and actively participating in</p>
        <div class="cert-event"><?= e($c['title']) ?></div>
        <p class="cert-text">held on <b><?= e(ev_dates($c)) ?></b> at <b><?= e($c['venue']) ?></b></p>
        <div class="cert-foot">
            <div class="cert-sign">
                <div class="cert-signature"><?= e(CERT_SIGNER_NAME) ?></div>
                <div class="cert-line"></div>
                <b><?= e(CERT_SIGNER_NAME) ?></b>
                <span><?= e(CERT_SIGNER_TITLE) ?></span>
            </div>
            <div class="cert-seal">
                <i class="bi bi-award-fill"></i>OFFICIAL
                <br>
                SEAL
            </div>
            <div class="cert-sign">
                <div class="cert-signature" style="transform:rotate(-1deg)">
                    <?= e(date('j M Y', strtotime($c['certificate_issued_at']))) ?>
                </div>
                <div class="cert-line"></div>
                <b>Date of issue</b>
                <span>Certificate ID <span class="code"><?= e($c['ticket_code']) ?></span></span>
                <span>
                    E-signature
                    <span class="code"><?= e(cert_sig($c['ticket_code'], $c['certificate_issued_at'])) ?></span>
                </span>
            </div>
        </div>
        <div class="cert-small mt-4" style="font-size:.76rem">
            Verify this certificate at
            <b>verify.php</b>
            using the Certificate ID and E-signature above.
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php';
