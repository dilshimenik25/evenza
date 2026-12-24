<?php
// PARTICIPANT dashboard. Every number on this page comes from the database.
require __DIR__ . '/../includes/auth.php';
require_role(['Participant']);
$user = $_SESSION['user'];
$uid = (int) $user['id'];

// Stat cards
$total = (int) db_val('SELECT COUNT(*) FROM registrations WHERE user_id=?', [$uid]);
$attended = (int) db_val(
    'SELECT COUNT(*) FROM registrations r JOIN attendance a ON a.registration_id=r.id WHERE r.user_id=?',
    [$uid],
);
$certs = (int) db_val('SELECT COUNT(*) FROM registrations WHERE user_id=? AND certificate_issued_at IS NOT NULL', [
    $uid,
]);
$payDue = (int) db_val(
    'SELECT COUNT(*) FROM registrations r JOIN events e ON e.id=r.event_id
                          WHERE r.user_id=? AND e.deleted_at IS NULL AND COALESCE(e.end_date,e.event_date)>=CURDATE() AND r.payment_status="Unpaid"
                            AND r.amount_due>0 AND r.waiver_status<>"Approved"',
    [$uid],
);
$upcoming = (int) db_val(
    'SELECT COUNT(*) FROM events WHERE COALESCE(end_date,event_date)>=CURDATE() AND deleted_at IS NULL AND status="Published"',
);

// My upcoming tickets (first one is the "next event" highlight)
$mine = db_all(
    'SELECT r.ticket_code, r.status, r.payment_status, r.ticket_name, r.guest_name, r.amount_due, r.waiver_status,
                       e.id AS event_id, e.title, e.venue, e.event_date, e.end_date, e.start_time, e.end_time
                  FROM registrations r JOIN events e ON e.id=r.event_id
                 WHERE r.user_id=? AND COALESCE(e.end_date,e.event_date)>=CURDATE() AND e.deleted_at IS NULL
                 ORDER BY e.event_date, e.start_time, r.id LIMIT 4',
    [$uid],
);
$nextEv = $mine[0] ?? null;
$daysTo = $nextEv ? max(0, (int) round((strtotime($nextEv['event_date']) - strtotime(date('Y-m-d'))) / 86400)) : 0;

// Attendance rate: tickets for finished events that were checked in
$past = (int) db_val(
    'SELECT COUNT(*) FROM registrations r JOIN events e ON e.id=r.event_id WHERE r.user_id=? AND COALESCE(e.end_date,e.event_date)<CURDATE() AND e.deleted_at IS NULL',
    [$uid],
);
$attPast = (int) db_val(
    'SELECT COUNT(*) FROM registrations r JOIN events e ON e.id=r.event_id JOIN attendance a ON a.registration_id=r.id
                         WHERE r.user_id=? AND COALESCE(e.end_date,e.event_date)<CURDATE()',
    [$uid],
);
$missed = max(0, $past - $attPast);
$rate = $past ? round(($attPast / $past) * 100) : 0;
$pAtt = $past ? ($attPast / $past) * 100 : 0;
$donut = $past ? "conic-gradient(#7c3aed 0 {$pAtt}%, #e5e7eb {$pAtt}% 100%)" : 'conic-gradient(#e5e7eb 0 100%)';

// Events to discover (ones I have not booked yet)
$discover = db_all(
    'SELECT e.id, e.title, e.category, e.venue, e.event_date, e.end_date, e.start_time, e.end_time, e.capacity,
                           (SELECT COUNT(*) FROM registrations x WHERE x.event_id=e.id) AS registered
                      FROM events e
                     WHERE COALESCE(e.end_date,e.event_date)>=CURDATE() AND e.deleted_at IS NULL AND e.status="Published"
                       AND e.id NOT IN (SELECT event_id FROM registrations WHERE user_id=?)
                     ORDER BY e.event_date, e.start_time LIMIT 4',
    [$uid],
);

$stats = [
    [
        'My Tickets',
        $total,
        'bi-ticket-perforated',
        'participant/my_tickets.php',
        '',
        $upcoming . ' event(s) open to join',
    ],
    [
        'Events Attended',
        $attended,
        'bi-check2-circle',
        'participant/my_tickets.php',
        'good',
        $rate . '% attendance rate',
    ],
    [
        'Certificates',
        $certs,
        'bi-award',
        'participant/certificates.php',
        'warn',
        $certs ? 'Ready to download' : 'Earned after events',
    ],
    [
        'Payments Due',
        $payDue,
        'bi-credit-card',
        'participant/my_tickets.php',
        $payDue ? 'bad' : 'good',
        $payDue ? 'Pay to confirm your seat' : 'All settled',
    ],
];
$pageTitle = 'Participant Dashboard';
$layout = 'app';
$topbarLabel = 'Participant area';
$topbarTitle = 'Your EvenzA account';
$topbarLink = ['participant/browse_events.php', 'bi-calendar3', 'Upcoming events'];
require __DIR__ . '/../includes/header.php';
?>
<!-- Welcome banner -->
<div class="welcome-banner mb-4">
    <div>
        <div class="date"><?= date('l, F j') ?></div>
        <h1 class="h3 fw-bold mb-1"><?= greeting() ?>, <?= e(explode(' ', $user['name'])[0]) ?></h1>
        <div class="sub">
            <?php if ($nextEv): ?>
                Your next event is
                <b><?= e($nextEv['title']) ?></b>
                <?= $daysTo === 0 ? 'today' : ($daysTo === 1 ? 'tomorrow' : "in $daysTo days") ?>.
            <?php else: ?>
                You have no upcoming events yet. Find one you like and register.
            <?php endif; ?>
        </div>
    </div>
    <a href="participant/browse_events.php" class="btn-light-ev"><i class="bi bi-search me-2"></i>Browse events</a>
</div>
<!-- Stats -->
<div class="row g-3 mb-3">
    <?php foreach ($stats as $s): ?>
        <div class="col-6 col-xl-3">
            <a href="<?= e($s[3]) ?>" class="cardx-link">
                <div class="cardx stat-card">
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary fw-medium"><?= e($s[0]) ?></span>
                        <div class="stat-icon <?= e($s[4]) ?>"><i class="bi <?= e($s[2]) ?>"></i></div>
                    </div>
                    <div class="stat-val my-1"><?= (int) $s[1] ?></div>
                    <span class="sub"><?= e($s[5]) ?></span>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>
<!-- Next event / attendance -->
<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="cardx">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="card-title">My upcoming tickets</h2>
                    <div class="sub">Events you have registered for</div>
                </div>
                <a class="auth-link" href="participant/my_tickets.php">View all tickets</a>
            </div>
            <?php if (!$mine): ?>
                <div class="text-center py-4">
                    <i class="bi bi-ticket-perforated fs-1 text-secondary"></i>
                    <div class="fw-semibold mt-2">No upcoming tickets</div>
                    <div class="sub mb-3">Register for an event to see your tickets here.</div>
                    <a class="btn btn-evenza btn-sm" href="participant/browse_events.php">Browse events</a>
                </div>
            <?php else: ?>
                <div class="next-ev mb-2">
                    <?php $ts = strtotime($nextEv['event_date']); ?>
                    <div class="datebox lg">
                        <small><?= strtoupper(date('M', $ts)) ?></small><span><?= date('d', $ts) ?></span>
                    </div>
                    <div>
                        <div class="date mb-1">Next event</div>
                        <div class="fw-bold fs-5 lh-sm"><?= e($nextEv['title']) ?></div>
                        <div class="sub">
                            <i class="bi bi-clock"></i>
                            <?= e(ev_time($nextEv)) ?>
                            &nbsp;<i class="bi bi-geo-alt"></i>
                            <?= e($nextEv['venue']) ?>
                        </div>
                    </div>
                    <div class="count">
                        <b><?= $daysTo ?></b><span><?= $daysTo === 1 ? 'day to go' : 'days to go' ?></span>
                    </div>
                </div>
                <?php foreach ($mine as $i => $t):

                if ($i === 0) {
                    continue;
                }
                $ts = strtotime($t['event_date']);
                ?>
                <a class="row-item link-row" href="participant/my_tickets.php">
                    <div class="datebox">
                        <small><?= strtoupper(date('M', $ts)) ?></small><span><?= date('d', $ts) ?></span>
                    </div>
                    <div class="flex-grow-1">
                        <div class="fw-semibold"><?= e($t['title']) ?></div>
                        <div class="sub"><?= e($t['ticket_name'] ?: 'General ticket') ?> · <?= e($t['venue']) ?></div>
                    </div>
                    <span class="pill <?= e($t['status']) ?>"><?= e($t['status']) ?></span>
                </a>
            <?php
            endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="cardx">
            <div class="mb-3">
                <h2 class="card-title">My attendance</h2>
                <div class="sub">Events that have finished</div>
            </div>
            <div class="donut" style="background:<?= $donut ?>">
                <div><b><?= $rate ?>%</b><span class="sub" style="font-size:.7rem">Attended</span></div>
            </div>
            <div class="legend">
                <div><i style="background:#7c3aed"></i>Attended<b><?= $attPast ?></b></div>
                <div><i style="background:#d1d5db"></i>Missed<b><?= $missed ?></b></div>
                <div><i style="background:#f59e0b"></i>Certificates<b><?= $certs ?></b></div>
            </div>
        </div>
    </div>
</div>
<!-- Discover / quick actions -->
<div class="row g-3">
    <div class="col-lg-8">
        <div class="cardx">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                <div>
                    <h2 class="card-title">Events you might like</h2>
                    <div class="sub"><?= $upcoming ?> upcoming event(s) on EvenzA</div>
                </div>
                <a class="auth-link" href="participant/browse_events.php">See all</a>
            </div>
            <?php if (!$discover): ?>
                <div class="sub py-4 text-center">You are registered for every upcoming event. 🎉</div>
            <?php endif; ?>
            <?php foreach ($discover as $ev):

            $ts = strtotime($ev['event_date']);
            $left = max(0, (int) $ev['capacity'] - (int) $ev['registered']);
            $pct = $ev['capacity'] ? min(100, round(($ev['registered'] / $ev['capacity']) * 100)) : 0;
            ?>
            <a class="row-item link-row" href="event.php?id=<?= (int) $ev['id'] ?>">
                <div class="datebox">
                    <small><?= strtoupper(date('M', $ts)) ?></small><span><?= date('d', $ts) ?></span>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold"><?= e($ev['title']) ?></div>
                    <div class="sub">
                        <?= e($ev['category']) ?>
                        ·
                        <i class="bi bi-geo-alt"></i>
                        <?= e($ev['venue']) ?>
                        ·
                        <?= e(ev_time($ev)) ?>
                    </div>
                    <div class="prog mt-2" style="max-width:260px"><span style="width:<?= $pct ?>%"></span></div>
                </div>
                <?php if ($left === 0): ?>
                    <span class="pill Full">Full</span>
                <?php else: ?>
                    <span class="pill <?= $pct >= 80 ? 'Almost' : 'Upcoming' ?>"><?= $left ?> seats left</span>
                <?php endif; ?>
            </a>
            <?php
            endforeach; ?>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="cardx">
            <div class="mb-3">
                <h2 class="card-title">Quick actions</h2>
                <div class="sub">Common tasks</div>
            </div>
            <div class="qa-grid">
                <a href="participant/browse_events.php" class="qa"><i class="bi bi-calendar2-plus"></i>Browse events</a>
                <a href="participant/my_tickets.php" class="qa"><i class="bi bi-qr-code"></i>My tickets</a>
                <a href="participant/certificates.php" class="qa"><i class="bi bi-award"></i>Certificates</a>
                <a href="profile.php" class="qa"><i class="bi bi-person-gear"></i>My profile</a>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php';
