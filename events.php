<?php
// PUBLIC page: anyone can view it. It shows only public event details (no names or attendance).
require __DIR__ . '/includes/auth.php';
$loggedIn = is_logged_in();
$role = $_SESSION['user']['role'] ?? '';
$home = $loggedIn ? home_for_role($role) : 'auth/login.php';

// DB QUERY: upcoming events (completed ones are hidden automatically) + how many seats are taken
$rows = db_all(
    'SELECT e.id, e.title, e.description, e.category, e.venue, e.event_date, e.end_date, e.start_time, e.end_time, e.capacity,
          COUNT(r.id) AS taken
     FROM events e
     LEFT JOIN registrations r ON r.event_id = e.id
    WHERE COALESCE(e.end_date, e.event_date) >= CURDATE() AND e.deleted_at IS NULL AND e.status = "Published"
    GROUP BY e.id
    ORDER BY e.event_date, e.start_time',
);

$today = date('Y-m-d');
$events = [];
foreach ($rows as $r) {
    $ts = strtotime($r['event_date']);
    $left = max(0, $r['capacity'] - $r['taken']);
    $events[] = [
        'id' => (int) $r['id'],
        'mon' => strtoupper(date('M', $ts)),
        'day' => date('d', $ts),
        'full' => ev_dates($r, true),
        'title' => $r['title'],
        'time' => ev_time($r),
        'venue' => $r['venue'],
        'cat' => $r['category'],
        'desc' => $r['description'],
        'left' => $left,
        'pct' => $r['capacity'] ? round(($r['taken'] / $r['capacity']) * 100) : 0,
        'url' => event_url((int) $r['id']),
        'today' => ev_is_today($r),
        'online' => stripos($r['venue'], 'online') !== false,
    ];
}
$cats = [];
foreach ($events as $x) {
    foreach (split_categories($x['cat']) as $c) {
        $cats[$c] = $c;
    };
}
$cats = array_values($cats);
sort($cats);
$pageTitle = 'Upcoming Events';
$layout = 'public';
require __DIR__ . '/includes/header.php';
?>

<header class="hero">
    <div class="wrap">
        <h1>Find your next event</h1>
        <p>Browse upcoming events across Sri Lanka. Sign in when you are ready to register and get your QR ticket.</p>
    </div>
</header>

<main class="page-main">
    <div class="filters">
        <div class="search">
            <i class="bi bi-search"></i><input type="search" id="q" placeholder="Search events or venues..." aria-label="Search events">
        </div>
        <div class="d-flex flex-wrap gap-2" id="chips">
            <button type="button" class="chip active" data-cat="">All</button>
            <?php foreach ($cats as $c): ?>
                <button type="button" class="chip" data-cat="<?= e($c) ?>"><?= e($c) ?></button>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="row g-3 mt-1" id="grid">
        <?php foreach ($events as $ev): ?>
            <div class="col-md-6 col-lg-4 ev-item" data-cat="|<?= e(implode('|', split_categories($ev['cat']))) ?>|"
            data-text="<?= e(strtolower($ev['title'] . ' ' . $ev['venue'] . ' ' . $ev['cat'])) ?>">
                <div class="cardx cardx-col">
                    <div class="d-flex gap-3 mb-3">
                        <div class="datebox lg <?= $ev['today'] ? 'live' : '' ?>">
                            <small><?= $ev['mon'] ?></small><span><?= $ev['day'] ?></span>
                        </div>
                        <div>
                            <div class="fw-bold" style="font-size:1.05rem"><?= e($ev['title']) ?></div>
                            <div class="d-flex gap-1 mt-1 flex-wrap">
                                <?= category_pills($ev['cat']) ?>
                                <?php if ($ev['today']): ?>
                                    <span class="pill Ongoing">Happening today</span>
                                <?php endif; ?>
                                <?php if ($ev['online']): ?>
                                    <span class="pill">Online</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php
                    $d = trim((string) $ev['desc']);
                    $short = mb_strlen($d) > 180 ? rtrim(mb_substr($d, 0, 180)) . '…' : $d;
                    ?>
                    <p class="sub mb-3">
                        <?= e($d !== '' ? preg_replace('/\s+/', ' ', $short) : 'Details coming soon. Open the event to learn more.') ?>
                        <?php if (mb_strlen($d) > 180): ?>
                            <a href="event.php?id=<?= $ev['id'] ?>" class="auth-link">Read more</a>
                        <?php endif; ?>
                    </p>
                    <div class="sub mb-1"><i class="bi bi-calendar3 me-1"></i><?= e($ev['full']) ?></div>
                    <div class="sub mb-1"><i class="bi bi-clock me-1"></i><?= e($ev['time']) ?></div>
                    <div class="sub mb-3"><i class="bi bi-geo-alt me-1"></i><?= e($ev['venue']) ?></div>
                    <div class="ev-qr mb-3">
                        <div class="ev-qr-box" data-url="<?= e($ev['url']) ?>" title="Scan with your phone to open this event">
                        </div>
                        <div class="sub">
                            <i class="bi bi-qr-code-scan me-1"></i><b>Scan with your phone</b>
                            <br>
                            to see this event’s details
                        </div>
                    </div>
                    <div class="mt-auto">
                        <div class="prog mb-1"><span style="width:<?= (int) $ev['pct'] ?>%"></span></div>
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="sub"><?= (int) $ev['left'] ?> seats left</span>
                            <?php if ($ev['left'] === 0): ?>
                                <span class="pill Full">Fully booked</span>
                            <?php elseif ($ev['pct'] >= 85): ?>
                                <span class="pill Almost">Almost full</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($ev['left'] === 0): ?>
                            <button class="btn btn-ghost w-100" disabled>Fully booked</button>
                        <?php elseif ($role === 'Administrator'): ?>
                            <a href="admin/dashboard.php" class="btn btn-ghost w-100">Manage in dashboard</a>
                        <?php else: ?>
                            <a href="event.php?id=<?= $ev['id'] ?>" class="btn btn-evenza w-100">
                                <?= $loggedIn ? 'View details &amp; register' : 'View details' ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div id="none" class="text-center sub py-5" style="display:<?= $events ? 'none' : 'block' ?>">
        <i class="bi bi-calendar-x fs-1 d-block mb-2"></i>No events found.
    </div>
</main>
<?php
$pageScripts = ['https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js', 'assets/js/events.js'];
require __DIR__ . '/includes/footer.php';
