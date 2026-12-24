<?php
// QR code of one event (admin). The QR opens the event's public page.
require __DIR__ . '/../includes/auth.php';
require_role(['Administrator']);
$ev = db_row('SELECT * FROM events WHERE id = ? AND deleted_at IS NULL', [(int)($_GET['id'] ?? 0)]);
if (!$ev) { http_response_code(404); exit('Event not found'); }
$url = event_url((int)$ev['id']);
render_head('Event QR – ' . $ev['title']); ?>
<body class="auth-page">
<main class="box text-center">
  <h1 class="h5 fw-bold mb-1"><?= e($ev['title']) ?></h1>
  <p class="sub mb-3"><?= e(ev_dates($ev, true)) ?> · <?= e(ev_time($ev)) ?><br><?= e($ev['venue']) ?></p>
  <div id="qr" class="d-flex justify-content-center mb-3"></div>
  <div class="d-flex justify-content-center gap-2 mb-3">
    <button type="button" class="btn btn-evenza btn-icon" id="dl" title="Download QR image" aria-label="Download QR image"><i class="bi bi-download"></i></button>
    <button type="button" class="btn btn-outline-secondary btn-icon" onclick="window.print()" title="Print" aria-label="Print"><i class="bi bi-printer"></i></button>
  </div>
  <a class="auth-link" href="admin/events.php?view=<?= (int)$ev['id'] ?>">Back to event</a>
</main>
<?php render_footer(); ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
  var box = document.getElementById('qr');
  new QRCode(box, { text: <?= json_encode($url) ?>, width: 240, height: 240, colorDark: '#000000', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
  document.getElementById('dl').addEventListener('click', function () {
    var c = box.querySelector('canvas'), a = document.createElement('a');
    a.href = c.toDataURL('image/png'); a.download = 'event-<?= (int)$ev['id'] ?>-qr.png'; a.click();
  });
</script>
</body>
</html>
