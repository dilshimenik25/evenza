<?php
// PUBLIC: anyone can check that a certificate is genuine (Certificate ID + E-signature). No sign-in needed.
require __DIR__ . '/includes/auth.php';

$code = strtoupper(trim(is_string($_GET['code'] ?? null) ? $_GET['code'] : ''));
$sig = strtoupper(trim(is_string($_GET['sig'] ?? null) ? $_GET['sig'] : ''));
$checked = $code !== '' && $sig !== '';
$c = null;
if ($checked) {
    // Same rule as certificate.php: the person attended AND the certificate is still issued.
    $c = db_row(
        'SELECT r.ticket_code, r.guest_name, r.certificate_issued_at,
                u.full_name, e.title, e.event_date, e.end_date, e.venue
           FROM registrations r
           JOIN users u      ON u.id = r.user_id
           JOIN events e     ON e.id = r.event_id
           JOIN attendance a ON a.registration_id = r.id
          WHERE r.ticket_code = ? AND r.certificate_issued_at IS NOT NULL',
        [$code],
    );
    if ($c && !hash_equals(cert_sig($c['ticket_code'], $c['certificate_issued_at']), $sig)) {
        $c = null;
    }
}

if ($c) {
    $holder = seat_name($c['guest_name'], $c['full_name']);
    $pageTitle = 'Certificate – ' . $holder;
    $layout = 'plain';
    $bodyClass = 'cert-page';
    $hideFooter = true;
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="cert-actions">
        <span class="pill Approved"><i class="bi bi-patch-check-fill me-1"></i>Verified: genuine certificate</span>
        <button type="button" class="btn btn-evenza" onclick="window.print()">
            <i class="bi bi-printer"></i>Print / Save as PDF
        </button>
    </div>
    <?php
    require __DIR__ . '/includes/certificate_view.php';
    require __DIR__ . '/includes/footer.php';
    exit();
}

$pageTitle = 'Verify certificate';
$layout = 'public';
require __DIR__ . '/includes/header.php';
?>
<div class="container py-4" style="max-width:640px">
    <h1 class="h3 fw-bold mb-3">Verify a certificate</h1>
    <?php if ($checked): ?>
        <div class="alert alert-danger">
            <b>Not verified.</b> The ID and E-signature do not match an issued certificate.
        </div>
    <?php endif; ?>
    <form method="get" action="verify.php" class="cardx">
        <label class="form-label" for="code">Certificate ID</label>
        <input class="form-control mb-3" id="code" name="code" value="<?= e($code) ?>" required>
        <label class="form-label" for="sig">E-signature</label>
        <input class="form-control mb-3" id="sig" name="sig" value="<?= e($sig) ?>" required>
        <button class="btn btn-evenza w-100" type="submit">Verify</button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php';
