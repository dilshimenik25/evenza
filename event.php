<?php
// Event details page: full description, price in LKR, date, time, venue and a register button.
require __DIR__ . '/includes/auth.php';
$loggedIn = is_logged_in(); $role = $_SESSION['user']['role'] ?? ''; $uid = (int)($_SESSION['user']['id'] ?? 0);
$home = $loggedIn ? home_for_role($role) : 'login.php';
$id = (int)($_GET['id'] ?? 0);
$ev = db_row('SELECT e.*, (SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id) AS taken FROM events e WHERE e.id=?', [$id]);
if (!$ev) { http_response_code(404); flash('warning', 'Event not found.'); redirect($loggedIn && $role === 'Participant' ? 'browse_events.php' : 'events.php'); }
$tickets = ticket_types($id);
$left = max(0, (int)$ev['capacity'] - (int)$ev['taken']);
$past = $ev['event_date'] < date('Y-m-d');
$ts = strtotime($ev['event_date']);
$back = ($role === 'Participant') ? 'browse_events.php' : 'events.php';
$scan = !empty($_GET['scan']);
// Venue map: use the admin's Google Maps link if given, otherwise search Google Maps by venue name.
// (No map for online events.)
$isOnline = stripos($ev['venue'], 'online') !== false;
$mapLink  = !empty($ev['map_url']) ? $ev['map_url'] : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($ev['venue']);
$mapEmbed = 'https://www.google.com/maps?q=' . rawurlencode($ev['venue']) . '&output=embed';
if ($scan) {
  // Next upcoming event (other than this one) for the "Skip" button; wraps around, else back to the list.
  $others = db_all('SELECT id FROM events WHERE event_date>=CURDATE() AND id<>? ORDER BY event_date,start_time,id', [$id]);
  $nextId = 0;
  foreach ($others as $o) { if ((int)$o['id'] > $id) { $nextId = (int)$o['id']; break; } }
  if (!$nextId && $others) $nextId = (int)$others[0]['id'];
  $skipUrl = $nextId ? 'event.php?scan=1&id=' . $nextId : 'events.php';
  $self = 'event.php?scan=1&id=' . $id;
  render_head($ev['title']); ?>
<body class="scan-page">
<div class="scan-sheet" role="dialog" aria-modal="true" aria-label="Event details">
  <a href="events.php" class="scan-close" id="scanClose" aria-label="Cancel and close"><i class="bi bi-x-lg"></i></a>
  <div class="scan-body">
    <div class="d-flex flex-wrap gap-2 mb-2"><span class="pill"><?= e($ev['category']) ?></span><?php if ($past): ?><span class="pill Completed">Event ended</span><?php endif; ?></div>
    <h1 class="h3 fw-bold mb-3"><?= e($ev['title']) ?></h1>
    <div class="ev-facts">
      <div><span class="k">Date</span><span class="c">:</span><span class="v"><?= date('l, j F Y', $ts) ?></span></div>
      <div><span class="k">Time</span><span class="c">:</span><span class="v"><?= e(fmt_time($ev['start_time'])) ?> onwards</span></div>
      <div><span class="k">Venue</span><span class="c">:</span><span class="v"><?= e($ev['venue']) ?><?php if (!$isOnline): ?><br><a href="<?= e($mapLink) ?>" target="_blank" rel="noopener" class="auth-link"><i class="bi bi-geo-alt-fill me-1"></i>View on map · Get directions</a><?php endif; ?></span></div>
      <div><span class="k">Ticket price</span><span class="c">:</span><span class="v fw-bold" style="color:var(--ev-primary)"><?= e(price_label($tickets)) ?></span></div>
      <div><span class="k">Seats left</span><span class="c">:</span><span class="v"><?= $left ?></span></div>
    </div>
    <h2 class="h6 fw-bold mt-4 mb-2">About this event</h2>
    <div class="ev-desc"><?= format_description((string)$ev['description']) ?></div>
  </div>
  <div class="scan-actions">
    <?= flash_render() ?>
    <?php if ($past): ?><button class="btn btn-secondary" disabled>Event ended</button>
    <?php elseif ($role === 'Administrator'): ?><a href="admin_events.php?edit=<?= (int)$ev['id'] ?>" class="btn btn-evenza">Edit this event</a>
    <?php elseif (!$loggedIn): ?><a href="login.php?next=<?= urlencode($self) ?>" class="btn btn-evenza"><i class="bi bi-box-arrow-in-right me-1"></i>Sign in to join</a>
    <?php else: ?><?= participant_action_html($ev, $tickets, $left, $uid, true) ?>
    <?php endif; ?>
    <a href="<?= e($skipUrl) ?>" class="btn btn-outline-secondary"><i class="bi bi-skip-forward me-1"></i><?= $nextId ? 'Skip · check another event' : 'Skip · browse all events' ?></a>
    <a href="events.php" class="scan-cancel" id="scanCancel">Cancel</a>
  </div>
</div>
<?php render_footer(); ?>
<script src="assets/js/seats.js"></script>
<script>
  // Cancel / X: close this tab if the browser allows it (opened by a scan), otherwise go to the events list.
  ['scanClose','scanCancel'].forEach(function (id) {
    document.getElementById(id).addEventListener('click', function (ev) {
      ev.preventDefault(); var href = this.href; window.close(); setTimeout(function () { location.href = href; }, 150);
    });
  });
</script>
</body></html>
<?php
  exit;
}
render_head($ev['title']); ?>
<body>
<nav class="nav-top"><div class="wrap">
  <a href="events.php" class="brand"><div class="logo-icon"><?= logo_svg() ?></div><div><b>EvenzA</b><small>EVENT &amp; ATTENDANCE</small></div></a>
  <div class="d-flex gap-2">
    <?php if ($loggedIn): ?><a href="<?= e($home) ?>" class="btn-ghost"><i class="bi bi-grid me-1"></i>My dashboard</a>
    <?php else: ?><a href="login.php" class="btn-ghost">Sign In</a><a href="register.php" class="btn btn-evenza">Sign Up</a><?php endif; ?>
  </div>
</div></nav>
<main class="page-main"><div class="ev-detail">
  <a href="<?= e($back) ?>" class="auth-link d-inline-block mb-3"><i class="bi bi-arrow-left me-1"></i>Back to events</a>
  <?= flash_render() ?>
  <div class="cardx">
    <div class="d-flex flex-wrap gap-2 mb-2"><span class="pill"><?= e($ev['category']) ?></span><?php if ($past): ?><span class="pill Completed">Event ended</span><?php endif; ?></div>
    <h1 class="h3 fw-bold mb-3"><?= e($ev['title']) ?></h1>
    <div class="ev-facts mb-4">
      <div><span class="k">Date</span><span class="c">:</span><span class="v"><?= date('l, j F Y', $ts) ?></span></div>
      <div><span class="k">Time</span><span class="c">:</span><span class="v"><?= e(fmt_time($ev['start_time'])) ?> onwards</span></div>
      <div><span class="k">Venue</span><span class="c">:</span><span class="v"><?= e($ev['venue']) ?><?php if (!$isOnline): ?><br><a href="<?= e($mapLink) ?>" target="_blank" rel="noopener" class="auth-link"><i class="bi bi-geo-alt-fill me-1"></i>View on map · Get directions</a><?php endif; ?></span></div>
      <div><span class="k">Ticket price</span><span class="c">:</span><span class="v fw-bold" style="color:var(--ev-primary)"><?= e(price_label($tickets)) ?></span></div>
    </div>
    <?php if (!$isOnline): ?>
    <h2 class="h5 fw-bold">Location</h2>
    <div class="mb-4" style="border-radius:14px;overflow:hidden;border:1px solid var(--ev-line)">
      <iframe src="<?= e($mapEmbed) ?>" title="Map of <?= e($ev['venue']) ?>" width="100%" height="280" style="border:0;display:block" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
    </div>
    <?php else: ?>
    <div class="sub mb-4"><i class="bi bi-camera-video me-1"></i>This is an online event. No physical venue.</div>
    <?php endif; ?>
    <h2 class="h5 fw-bold">About this event</h2>
    <div class="ev-desc mb-4"><?= format_description((string)$ev['description']) ?></div>
    <div class="d-flex flex-wrap align-items-center gap-3 border-top pt-3">
      <span class="sub"><i class="bi bi-people me-1"></i><?= $left ?> seat(s) remaining</span>
      <span class="sub"><i class="bi bi-credit-card me-1"></i>Pay by Visa or Mastercard</span>
      <div class="ms-auto">
      <?php if ($past): ?><button class="btn btn-secondary" disabled>Event ended</button>
      <?php elseif ($role === 'Administrator'): ?><a href="admin_events.php?edit=<?= (int)$ev['id'] ?>" class="btn btn-ghost">Edit this event</a>
      <?php elseif (!$loggedIn): ?><a href="login.php?next=<?= urlencode('event.php?id=' . (int)$ev['id']) ?>" class="btn btn-evenza">Sign in to register</a>
      <?php endif; ?>
      </div>
    </div>
    <?php if (!$past && $loggedIn && $role === 'Participant'): ?><div class="mt-3"><?= participant_action_html($ev, $tickets, $left, $uid, false) ?></div><?php endif; ?>
  </div>
</div></main>
<?php render_footer(); ?>
<script src="assets/js/seats.js"></script>
</body></html>