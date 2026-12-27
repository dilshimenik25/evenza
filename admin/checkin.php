<?php
// QR check-in screen for administrators / door staff.
// Scan a ticket QR with the camera, use a USB/Bluetooth scanner, or type the code.
require __DIR__ . '/../includes/auth.php';
require_role(['Administrator']);

$eventId = (int) ($_GET['event'] ?? ($_POST['event_id'] ?? 0));

/* ---- AJAX: check a ticket in (returns JSON so the scanner keeps running) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wantsJson = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    if (!csrf_ok()) {
        $res = ['ok' => false, 'level' => 'danger', 'msg' => 'Session expired. Reload the page and try again.'];
    } elseif ((int) ($_POST['seats'] ?? 0) < 0) {
        $res = ['ok' => false, 'level' => 'danger', 'msg' => 'Seats cannot be a negative number.'];
    } else {
        $res = checkin_ticket((string) ($_POST['code'] ?? ''), $eventId, (int) ($_POST['seats'] ?? 0));
    }
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($res + ['feed' => checkin_feed($eventId)]);
        exit();
    }
    flash($res['level'], $res['msg']); // no-JavaScript fallback
    redirect('admin/checkin.php' . ($eventId ? '?event=' . $eventId : ''));
}

/* ---- AJAX: live numbers and lists ---- */
if (isset($_GET['feed'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(checkin_feed($eventId));
    exit();
}

// Events to choose from: today's first, then the nearest others.
$events = db_all('SELECT id, title, event_date, end_date, start_time FROM events WHERE deleted_at IS NULL
                   ORDER BY (CURDATE() BETWEEN event_date AND COALESCE(end_date, event_date)) DESC, ABS(DATEDIFF(event_date, CURDATE())), start_time LIMIT 60');
$feed = checkin_feed($eventId);

$menu = [
    ['Dashboard', 'bi-grid', 'admin/dashboard.php'],
    ['Events', 'bi-calendar3', 'admin/events.php'],
    ['Participants', 'bi-people', 'admin/participants.php'],
    ['Student letters', 'bi-mortarboard', 'admin/student_letters.php'],
    ['Check-in', 'bi-upc-scan', 'admin/checkin.php', true],
    ['Events Summary', 'bi-calendar-event', 'admin/summary.php'],
    ['Event reports', 'bi-file-earmark-spreadsheet', 'admin/reports.php'],
    ['My Profile', 'bi-person', 'profile.php'],
];
$pageTitle = 'QR Check-in';
$layout = 'app';
$topbarLabel = 'Admin area';
$topbarTitle = 'QR check-in';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div class="ph-text">
        <h1>QR check-in</h1>
        <div class="sub">
            Scan the QR code on the participant’s phone to record attendance. One QR covers a whole group booking: it admits all the seats at once (or type a number in “Seats” to admit only some). Arrivals more than 15 minutes after the start time are marked Late.
        </div>
    </div>
    <form method="get" class="d-flex align-items-center gap-2">
        <label class="sub mb-0" for="eventPick">Event</label>
        <select class="form-select" id="eventPick" name="event" onchange="this.form.submit()" style="min-width:260px">
            <option value="0" <?= !$eventId ? 'selected' : '' ?>>All of today’s events</option>
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $eventId === (int) $ev['id'] ? 'selected' : '' ?>>
                    <?= e($ev['title']) ?>
                    ·
                    <?= ev_is_today($ev) ? 'Today' : ev_dates($ev) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-evenza btn-sm">Go</button></noscript>
    </form>
</div>
<div class="row g-3 mb-3" id="ciStats">
    <div class="col-6 col-lg-3">
        <div class="cardx">
            <div class="sub">Expected (approved)</div>
            <div class="ci-num" id="stExpected"><?= $feed['expected'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="cardx">
            <div class="sub">Checked in</div>
            <div class="ci-num text-success" id="stIn"><?= $feed['in'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="cardx">
            <div class="sub">Late arrivals</div>
            <div class="ci-num" style="color:var(--ev-warn)" id="stLate"><?= $feed['late'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="cardx">
            <div class="sub">Still to arrive</div>
            <div class="ci-num" id="stLeft"><?= $feed['left'] ?></div>
        </div>
    </div>
</div>
<div class="prog mb-4" title="Check-in progress">
    <span id="stBar" style="width:<?= $feed['expected'] ? round(($feed['in'] / $feed['expected']) * 100) : 0 ?>%">
    </span>
</div>
<div class="row g-3">
    <!-- Scanner -->
    <div class="col-lg-5">
        <div class="cardx">
            <h2 class="card-title">Scan QR code</h2>
            <div class="ci-cam" id="camWrap" hidden>
                <video id="camVideo" playsinline muted></video>
                <div class="ci-frame"></div>
            </div>
            <canvas id="camCanvas" hidden></canvas>
            <div class="d-flex gap-2 mb-3">
                <button type="button" class="btn btn-evenza" id="camBtn">
                    <i class="bi bi-camera-video me-1"></i>Start camera
                </button>
                <button type="button" class="btn-ghost" id="camSwitch" hidden>
                    <i class="bi bi-arrow-repeat me-1"></i>Switch camera
                </button>
            </div>
            <div class="sub mb-3" id="camHint"></div>
            <form method="post" id="codeForm" class="d-flex gap-2" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="event_id" id="eventId" value="<?= (int) $eventId ?>">
                <input class="form-control code text-uppercase" id="codeInput" name="code" placeholder="QR code" maxlength="60" required autofocus>
                <input class="form-control" style="max-width:90px" type="number" min="1" max="500" name="seats" id="seatsInput" placeholder="Seats" title="Optional: admit only this many seats of a group booking. Leave empty to admit everyone.">
                <button class="btn btn-evenza text-nowrap flex-shrink-0" type="submit">Check in</button>
            </form>
            <div class="ci-result" id="ciResult" hidden aria-live="polite">
                <i class="bi" id="ciIcon"></i>
                <div>
                    <div class="ci-title" id="ciTitle"></div>
                    <div class="ci-sub" id="ciSub"></div>
                </div>
            </div>
        </div>
    </div>
    <!-- Lists -->
    <div class="col-lg-7">
        <div class="cardx h-auto mb-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <h2 class="card-title mb-0">Recent check-ins</h2>
                <span class="sub" id="liveTag"><i class="bi bi-broadcast me-1"></i>Live</span>
            </div>
            <div id="recentList"></div>
        </div>
        <div class="cardx h-auto">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <h2 class="card-title mb-0">Waiting to arrive <span class="sub" id="waitCount"></span></h2>
                <input type="search" class="form-control form-control-sm" id="waitSearch" placeholder="Search name or code…" style="max-width:220px" aria-label="Search waiting list">
            </div>
            <div class="sub mb-2">No QR? Find the person here and check them in manually.</div>
            <div id="waitList" class="ci-wait"></div>
        </div>
    </div>
</div>
<script>
    window.CHECKIN = <?= json_encode(['csrf' => csrf_token(), 'event' => $eventId, 'feed' => $feed]) ?>;
</script>
<?php
$pageScripts = ['https://cdnjs.cloudflare.com/ajax/libs/jsQR/1.4.0/jsQR.min.js', 'assets/js/checkin.js'];
require __DIR__ . '/../includes/footer.php';
