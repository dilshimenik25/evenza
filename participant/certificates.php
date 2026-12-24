<?php
// PARTICIPANT: my certificates (earned ones as cards, and attended events still waiting for the organiser to issue one).
require __DIR__ . '/../includes/auth.php';
require_role(['Participant']);
$user = $_SESSION['user'];
$uid = (int) $user['id'];

$certificates = db_all(
    'SELECT r.ticket_code, r.guest_name, r.certificate_issued_at, e.title, e.event_date, e.end_date, e.venue
                          FROM registrations r JOIN events e ON e.id=r.event_id JOIN attendance a ON a.registration_id=r.id
                         WHERE r.user_id=? AND e.deleted_at IS NULL AND r.certificate_issued_at IS NOT NULL ORDER BY r.certificate_issued_at DESC',
    [$uid],
);
$pending = db_all(
    'SELECT e.title, e.event_date, e.end_date, MIN(r.ticket_code) AS ticket_code
                     FROM registrations r JOIN events e ON e.id=r.event_id JOIN attendance a ON a.registration_id=r.id
                    WHERE r.user_id=? AND e.deleted_at IS NULL AND r.certificate_issued_at IS NULL
                    GROUP BY e.id, e.title, e.event_date, e.end_date ORDER BY e.event_date DESC',
    [$uid],
);
// Registered (approved) events that are still to come or running now: certificate will follow after attendance.
$upcomingCert = db_all(
    'SELECT e.title, e.event_date, e.end_date, e.venue, MIN(r.ticket_code) AS ticket_code
                          FROM registrations r JOIN events e ON e.id=r.event_id
                         WHERE r.user_id=? AND r.status="Approved" AND e.deleted_at IS NULL AND NOT (TIMESTAMP(COALESCE(e.end_date,e.event_date), COALESCE(e.end_time,"23:59:59")) <= NOW())
                           AND NOT EXISTS (SELECT 1 FROM attendance a2 JOIN registrations r2 ON r2.id=a2.registration_id WHERE r2.user_id=r.user_id AND r2.event_id=r.event_id)
                         GROUP BY e.id, e.title, e.event_date, e.end_date, e.venue ORDER BY e.event_date',
    [$uid],
);
$count = count($certificates);
$inProgress = count($pending) + count($upcomingCert);
$attended = (int) db_val(
    'SELECT COUNT(DISTINCT r.event_id) FROM registrations r JOIN attendance a ON a.registration_id=r.id JOIN events e ON e.id=r.event_id WHERE r.user_id=? AND e.deleted_at IS NULL',
    [$uid],
);

$pageTitle = 'My Certificates';
$layout = 'app';
$topbarLabel = 'Participant area';
$topbarTitle = 'Your achievements';
require __DIR__ . '/../includes/header.php';
?>

<section class="cert-hero">
    <div class="ch-text">
        <div class="ch-kicker"><i class="bi bi-stars me-1"></i>Your achievements</div>
        <h1>My Certificates</h1>
        <p>
            Attend an event, get checked in at the door, and the organiser issues your certificate. Open it any time to print or save as PDF.
        </p>
    </div>
    <div class="ch-stats">
        <div><b><?= $count ?></b><small>Earned</small></div>
        <div><b><?= $inProgress ?></b><small>Pending</small></div>
        <div><b><?= $attended ?></b><small>Events attended</small></div>
    </div>
</section>
<?php if ($pending || $upcomingCert): ?>
    <section class="cert-pending">
        <div class="cp-head">
            <div class="cp-ico"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <h2>Certificates pending</h2>
                <p>These certificates are on the way. They appear in “Earned” as soon as the organiser issues them.</p>
            </div>
            <span class="cp-count"><?= $inProgress ?></span>
        </div>
        <div class="cp-grid">
            <?php foreach ($pending as $p): ?>
                <article class="cp-card">
                    <div class="cp-top">
                        <h3><?= e($p['title']) ?></h3>
                        <span class="pill Pending">Waiting for organiser</span>
                    </div>
                    <div class="sub"><i class="bi bi-calendar3 me-1"></i><?= e(ev_dates($p)) ?></div>
                    <ol class="cp-steps">
                        <li class="done"><i class="bi bi-check-lg"></i><span>Registered</span></li>
                        <li class="done"><i class="bi bi-check-lg"></i><span>Attended</span></li>
                        <li class="now"><i class="bi bi-award"></i><span>Certificate issued</span></li>
                    </ol>
                    <div class="cp-note">
                        <i class="bi bi-info-circle"></i>You attended this event. The organiser will issue your certificate soon.
                    </div>
                </article>
            <?php endforeach; ?>
            <?php foreach ($upcomingCert as $u):
            $live = ev_is_today($u); ?>

            <article class="cp-card">
                <div class="cp-top">
                    <h3><?= e($u['title']) ?></h3>
                    <span class="pill <?= $live ? 'Ongoing' : 'Upcoming' ?>">
                        <?= $live ? 'Happening now' : 'Upcoming event' ?>
                    </span>
                </div>
                <div class="sub">
                    <i class="bi bi-calendar3 me-1"></i><?= e(ev_dates($u)) ?>
                    ·
                    <i class="bi bi-geo-alt"></i>
                    <?= e($u['venue']) ?>
                </div>
                <ol class="cp-steps">
                    <li class="done"><i class="bi bi-check-lg"></i><span>Registered</span></li>
                    <li class="now"><i class="bi bi-qr-code-scan"></i><span>Attend &amp; check in</span></li>
                    <li><i class="bi bi-award"></i><span>Certificate issued</span></li>
                </ol>
                <div class="cp-note">
                    <i class="bi bi-info-circle"></i>Certificate pending: show your QR ticket at the door to qualify.
                </div>
            </article>
<?php
endforeach; ?>
</div>
</section>
<?php endif; ?>
<?php if (!$certificates): ?>
    <div class="cardx text-center cert-empty">
        <div class="ce-ico"><i class="bi bi-award"></i></div>
        <h2 class="h4 fw-bold mb-2">No certificates yet</h2>
        <p class="sub mb-4">Here is how you earn one:</p>
        <div class="ce-steps">
            <div><b><i class="bi bi-calendar-check"></i></b><span>Register for an event</span></div>
            <div><b><i class="bi bi-qr-code-scan"></i></b><span>Show your QR ticket at the door</span></div>
            <div><b><i class="bi bi-award"></i></b><span>Get your certificate after the event</span></div>
        </div>
        <a class="btn btn-evenza mt-4" href="participant/browse_events.php">
            <i class="bi bi-calendar3"></i>Browse events
        </a>
    </div>
<?php else: ?>
    <div class="cert-grid">
        <?php foreach ($certificates as $c):
        $sig = cert_sig($c['ticket_code'], $c['certificate_issued_at']); ?>

        <article class="cert-card">
            <div class="cc-preview">
                <div class="cc-frame">
                    <div class="cc-brand">EVENZA</div>
                    <div class="cc-title">Certificate of Participation</div>
                    <div class="cc-name"><?= e($user['name'] ?? '') ?></div>
                    <div class="cc-event"><?= e($c['title']) ?></div>
                    <div class="cc-seal"><i class="bi bi-award-fill"></i></div>
                </div>
                <span class="pill Approved cc-badge"><i class="bi bi-check2 me-1"></i>Earned</span>
            </div>
            <div class="cc-body">
                <h2><?= e($c['title']) ?></h2>
                <ul>
                    <li><i class="bi bi-calendar3"></i><?= e(ev_dates($c)) ?></li>
                    <li><i class="bi bi-geo-alt"></i><?= e($c['venue']) ?></li>
                    <li>
                        <i class="bi bi-patch-check"></i>Issued
                        <?= e(date('j M Y', strtotime($c['certificate_issued_at']))) ?>
                    </li>
                    <li>
                        <i class="bi bi-person"></i><?= e(seat_name($c['guest_name'], (string) ($user['name'] ?? ''))) ?>
                    </li>
                    <li><i class="bi bi-upc"></i><span class="code"><?= e($c['ticket_code']) ?></span></li>
                </ul>
                <div class="cc-actions">
                    <a class="btn btn-evenza" href="certificate.php?code=<?= rawurlencode($c['ticket_code']) ?>">
                        <i class="bi bi-eye"></i>View certificate
                    </a>
                    <a class="btn btn-outline-secondary" href="certificate.php?code=<?= rawurlencode($c['ticket_code']) ?>" target="_blank" rel="noopener" title="Opens the certificate in a new tab: use Print / Save as PDF">
                        <i class="bi bi-download"></i>Download
                    </a>
                    <button type="button" class="btn btn-outline-secondary btn-icon" data-copy="verify.php?code=<?= rawurlencode($c['ticket_code']) ?>&amp;sig=<?= e($sig) ?>" title="Copy a link that proves this certificate is genuine" aria-label="Copy verification link">
                        <i class="bi bi-link-45deg"></i>
                    </button>
                </div>
            </div>
        </article>
<?php
endforeach; ?>
</div>
<?php endif; ?>
<?php
$pageScripts = ['assets/js/certificates.js'];
require __DIR__ . '/../includes/footer.php';
