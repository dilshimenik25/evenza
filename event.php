<?php
// Event details page: full description, price in LKR, date, time, venue and a register button.
require __DIR__ . '/includes/auth.php';
$loggedIn = is_logged_in();
$role = $_SESSION['user']['role'] ?? '';
$uid = (int) ($_SESSION['user']['id'] ?? 0);
$home = $loggedIn ? home_for_role($role) : 'auth/login.php';
$id = (int) ($_GET['id'] ?? 0);
$ev = db_row(
    'SELECT e.*, (SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id) AS taken FROM events e WHERE e.id=? AND e.deleted_at IS NULL' .
        ($role === 'Administrator' ? '' : ' AND e.status = "Published"'),
    [$id],
);
if (!$ev) {
    http_response_code(404);
    flash('warning', 'Event not found.');
    redirect($loggedIn && $role === 'Participant' ? 'participant/browse_events.php' : 'events.php');
}
$tickets = ticket_types($id);
$left = max(0, (int) $ev['capacity'] - (int) $ev['taken']);
$past = ev_is_past($ev);
$ts = strtotime($ev['event_date']);
$back = $role === 'Participant' ? 'participant/browse_events.php' : 'events.php';
$scan = !empty($_GET['scan']);
// Venue map: use the admin's Google Maps link if given, otherwise search Google Maps by venue name.
// (No map for online events.)
$isOnline = stripos($ev['venue'], 'online') !== false;
$mapLink = !empty($ev['map_url'])
    ? $ev['map_url']
    : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($ev['venue']);
$mapEmbed = 'https://www.google.com/maps?q=' . rawurlencode($ev['venue']) . '&output=embed';
if ($scan) {

    // Next upcoming event (other than this one) for the "Skip" button; wraps around, else back to the list.
    $others = db_all(
        'SELECT id FROM events WHERE COALESCE(end_date,event_date)>=CURDATE() AND deleted_at IS NULL AND status="Published" AND id<>? ORDER BY event_date,start_time,id',
        [$id],
    );
    $nextId = 0;
    foreach ($others as $o) {
        if ((int) $o['id'] > $id) {
            $nextId = (int) $o['id'];
            break;
        }
    }
    if (!$nextId && $others) {
        $nextId = (int) $others[0]['id'];
    }
    $skipUrl = $nextId ? 'event.php?scan=1&id=' . $nextId : 'events.php';
    $self = 'event.php?scan=1&id=' . $id;
    $pageTitle = $ev['title'];
    $layout = 'plain';
    $bodyClass = 'scan-page';
    require __DIR__ . '/includes/header.php';
    ?>
<div class="scan-sheet" role="dialog" aria-modal="true" aria-label="Event details">
    <a href="events.php" class="scan-close" id="scanClose" aria-label="Cancel and close"><i class="bi bi-x-lg"></i></a>
    <div class="scan-body">
        <div class="d-flex flex-wrap gap-2 mb-2">
            <?= category_pills($ev['category']) ?>
            <?php if ($past): ?>
                <span class="pill Completed">Event ended</span>
            <?php endif; ?>
        </div>
        <h1 class="h3 fw-bold mb-3"><?= e($ev['title']) ?></h1>
        <div class="ev-facts">
            <div>
                <span class="k"><?= ev_days($ev) > 1 ? 'Dates' : 'Date' ?></span><span class="c">:</span><span class="v">
                    <?= e(ev_dates($ev, true)) ?><?= ev_days($ev) > 1 ? ' (' . ev_days($ev) . ' days)' : '' ?>
                </span>
            </div>
            <div><span class="k">Time</span><span class="c">:</span><span class="v"><?= e(ev_time($ev)) ?></span></div>
            <div>
                <span class="k">Venue</span><span class="c">:</span><span class="v">
                    <?= e($ev['venue']) ?>
                    <?php if (!$isOnline): ?>
                        <br>
                        <a href="<?= e($mapLink) ?>" target="_blank" rel="noopener" class="auth-link">
                            <i class="bi bi-geo-alt-fill me-1"></i>View on map · Get directions
                        </a>
                    <?php endif; ?>
                </span>
            </div>
            <div>
                <span class="k">Ticket price</span><span class="c">:</span><span class="v fw-bold" style="color:var(--ev-primary)"><?= e(price_label($tickets)) ?></span>
            </div>
            <div><span class="k">Seats left</span><span class="c">:</span><span class="v"><?= $left ?></span></div>
        </div>
        <h2 class="h6 fw-bold mt-4 mb-2">About this event</h2>
        <div class="ev-desc"><?= format_description((string) $ev['description']) ?></div>
    </div>
    <div class="scan-actions">
        <?= flash_render() ?>
        <?php if ($past): ?>
            <button class="btn btn-secondary" disabled>Event ended</button>
        <?php elseif ($role === 'Administrator'): ?>
            <a href="admin/events.php?view=<?= (int) $ev['id'] ?>" class="btn btn-evenza">Manage this event</a>
        <?php elseif (!$loggedIn): ?>
            <a href="auth/login.php?next=<?= urlencode($self) ?>" class="btn btn-evenza">
                <i class="bi bi-box-arrow-in-right me-1"></i>Sign in to join
            </a>
        <?php else: ?>
            <?= participant_action_html($ev, $tickets, $left, $uid, true) ?>
        <?php endif; ?>
        <a href="<?= e($skipUrl) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-skip-forward me-1"></i><?= $nextId ? 'Skip · check another event' : 'Skip · browse all events' ?>
        </a>
        <a href="events.php" class="scan-cancel" id="scanCancel">Cancel</a>
    </div>
</div>
<?php
$pageScripts = ['assets/js/seats.js', 'assets/js/scan.js'];
require __DIR__ . '/includes/footer.php';
exit();

}
$taken = (int) $ev['taken'];
$cap = max(1, (int) $ev['capacity']);
$pct = min(100, (int) round(($taken / $cap) * 100));
$hasFee = $tickets && max(array_map(fn($x) => (float) $x['price'], $tickets)) > 0;
$nDays = ev_days($ev);
$state = $past
    ? ['Completed', 'Event ended']
    : (ev_is_today($ev)
        ? ['Ongoing', 'Happening today']
        : ['Upcoming', 'Upcoming']);
$isStudentEv = !empty($ev['student_event']);
ob_start();
?>
<div class="evx">
    <a href="<?= e($back) ?>" class="evx-back">Back to events</a>
    <?= flash_render() ?>

    <section class="evx-hero">
        <div class="evx-tags">
            <?= category_pills($ev['category']) ?>
            <span class="pill <?= $state[0] ?>"><?= e($state[1]) ?></span>
            <?php if ($isStudentEv): ?>
                <span class="pill Approved"><i class="bi bi-mortarboard me-1"></i>School students welcome</span>
            <?php endif; ?>
            <?php if (!$hasFee): ?>
                <span class="pill Approved">Free event</span>
            <?php endif; ?>
        </div>
        <h1 class="evx-title"><?= e($ev['title']) ?></h1>
        <div class="evx-chips">
            <div class="evx-chip">
                <i class="bi bi-calendar3"></i>
                <div>
                    <small><?= $nDays > 1 ? 'Dates · ' . $nDays . ' days' : 'Date' ?></small><b><?= e(ev_dates($ev, true)) ?></b>
                </div>
            </div>
            <div class="evx-chip">
                <i class="bi bi-clock"></i>
                <div><small>Time</small><b><?= e(ev_time($ev)) ?></b></div>
            </div>
            <div class="evx-chip">
                <i class="bi bi-geo-alt"></i>
                <div><small>Venue</small><b><?= e($ev['venue']) ?></b></div>
            </div>
            <div class="evx-chip">
                <i class="bi bi-ticket-perforated"></i>
                <div><small>Ticket</small><b><?= e(price_label($tickets)) ?></b></div>
            </div>
        </div>
    </section>
    <div class="evx-grid">
        <div class="evx-left">
            <div class="cardx">
                <h2 class="evx-h"><i class="bi bi-info-circle me-2"></i>About this event</h2>
                <div class="ev-desc"><?= format_description((string) $ev['description']) ?></div>
            </div>
            <div class="cardx">
                <h2 class="evx-h"><i class="bi bi-geo-alt me-2"></i>Location</h2>
                <?php if (!$isOnline): ?>
                    <div class="mb-2">
                        <b><?= e($ev['venue']) ?></b>
                        ·
                        <a href="<?= e($mapLink) ?>" target="_blank" rel="noopener" class="auth-link">
                            <i class="bi bi-sign-turn-right me-1"></i>Get directions
                        </a>
                    </div>
                    <div class="evx-map">
                        <iframe src="<?= e($mapEmbed) ?>" title="Map of <?= e($ev['venue']) ?>" width="100%" height="300" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen>
                        </iframe>
                    </div>
                <?php else: ?>
                    <div class="sub">
                        <i class="bi bi-camera-video me-1"></i>This is an online event. No physical venue.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <aside class="evx-right">
            <div class="cardx evx-book">
                <div class="evx-price"><?= e(price_label($tickets)) ?></div>
                <div class="sub mb-3">
                    <?= $hasFee ? 'Pay by Visa or Mastercard · one QR ticket per booking' : 'No payment needed · one QR ticket per booking' ?>
                </div>
                <div class="evx-seats">
                    <div class="d-flex justify-content-between small mb-1">
                        <span>
                            <i class="bi bi-people me-1"></i><b><?= $left ?></b>
                            seat<?= $left === 1 ? '' : 's' ?>
                            left
                        </span><span class="sub"><?= $taken ?> / <?= (int) $ev['capacity'] ?> taken</span>
                    </div>
                    <div class="prog"><span style="width:<?= $pct ?>%"></span></div>
                </div>
                <div class="mt-3">
                    <?php if ($past): ?>
                        <button class="btn btn-secondary w-100" disabled>Event ended</button>
                    <?php elseif ($role === 'Administrator'): ?>
                        <a href="admin/events.php?view=<?= (int) $ev['id'] ?>" class="btn btn-evenza w-100">
                            <i class="bi bi-gear me-1"></i>Manage this event
                        </a>
                    <?php elseif (!$loggedIn): ?>
                        <a href="auth/login.php?next=<?= urlencode('event.php?id=' . (int) $ev['id']) ?>" class="btn btn-evenza w-100">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Sign in to register
                        </a>
                        <div class="sub text-center mt-2">
                            New here?
                            <a class="auth-link" href="auth/register.php">Create an account</a>
                        </div>
                    <?php elseif ($role === 'Participant'): ?>
                        <?= participant_action_html($ev, $tickets, $left, $uid, false) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="cardx evx-facts2">
                <div><i class="bi bi-qr-code"></i><span>QR code check-in at the entrance</span></div>
                <div><i class="bi bi-award"></i><span>Certificate for attendees</span></div>
                <?php if ($nDays > 1): ?>
                    <div><i class="bi bi-calendar-range"></i><span>Runs for <?= $nDays ?> days</span></div>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</div>
<?php
$page = ob_get_clean();
$pageTitle = $ev['title'];
if ($loggedIn) {
    $layout = 'app';
    $topbarLabel = $role === 'Administrator' ? 'Admin area' : 'Participant area';
    $topbarTitle = 'Event details';
    $activeMenu = $role === 'Administrator' ? 'admin/events.php' : 'participant/browse_events.php';
} else {
    $layout = 'public';
}
require __DIR__ . '/includes/header.php';
?>
<?php if ($loggedIn): ?>
    <?= $page ?>
<?php else: ?>
    <main class="page-main"><?= $page ?></main>
<?php endif; ?>
<?php
$pageScripts = ['assets/js/seats.js'];
require __DIR__ . '/includes/footer.php';
