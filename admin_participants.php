<?php
// ADMIN page: see all participants, view their details and registrations, edit, update and delete.
require __DIR__ . '/includes/auth.php'; require_role(['Administrator']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_ok()) { flash('danger', 'Session expired. Try again.'); redirect('admin_participants.php'); }
  $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);

  if ($act === 'create') {   // admin adds a new participant account
    $name = trim($_POST['full_name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $phone = trim($_POST['phone'] ?? ''); $pass = $_POST['password'] ?? '';
    $err = '';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $err = 'Enter the full name (2–100 characters).';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
    elseif ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) $err = 'Enter a valid phone number.';
    elseif (strlen($pass) < 8) $err = 'Password must be at least 8 characters.';
    if ($err) { $_SESSION['add_old'] = [$name, $email, $phone]; flash('danger', $err); redirect('admin_participants.php?add=1'); }
    try {
      db_run('INSERT INTO users (full_name, email, password_hash, role, phone) VALUES (?, ?, ?, "Participant", ?)', [$name, $email, password_hash($pass, PASSWORD_DEFAULT), $phone ?: null]);
      unset($_SESSION['add_old']);
      flash('success', 'Participant added. Share the email and password with them so they can sign in.');
      redirect('admin_participants.php?view=' . (int)db()->lastInsertId());
    } catch (PDOException $ex) {
      $_SESSION['add_old'] = [$name, $email, $phone];
      flash('danger', $ex->getCode() === '23000' ? 'That email is already registered.' : 'Could not save. Please try again.');
      redirect('admin_participants.php?add=1');
    }
  }
  $person = db_row('SELECT id, profile_picture FROM users WHERE id=? AND role="Participant"', [$id]);
  if (!$person) { flash('danger', 'Participant not found.'); redirect('admin_participants.php'); }

  if ($act === 'delete') {
    db_run('DELETE FROM users WHERE id=? AND role="Participant"', [$id]);   // registrations + attendance are removed too
    if ($person['profile_picture'] && strpos($person['profile_picture'], 'uploads/profiles/') === 0) @unlink(__DIR__ . '/' . $person['profile_picture']);
    flash('success', 'Participant deleted together with their registrations.'); redirect('admin_participants.php');
  }

  if ($act === 'save') {
    $name = trim($_POST['full_name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $phone = trim($_POST['phone'] ?? ''); $pass = $_POST['new_password'] ?? '';
    $err = '';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $err = 'Enter the full name (2–100 characters).';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
    elseif ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) $err = 'Enter a valid phone number.';
    elseif ($pass !== '' && strlen($pass) < 8) $err = 'New password must be at least 8 characters.';
    if ($err) { flash('danger', $err); redirect('admin_participants.php?edit=' . $id); }
    try {
      db_run('UPDATE users SET full_name=?, email=?, phone=? WHERE id=?', [$name, $email, $phone ?: null, $id]);
      if ($pass !== '') db_run('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
      flash('success', 'Participant details updated.');
    } catch (PDOException $ex) {
      flash('danger', $ex->getCode() === '23000' ? 'That email belongs to another account.' : 'Could not save. Please try again.');
      redirect('admin_participants.php?edit=' . $id);
    }
    redirect('admin_participants.php?view=' . $id);
  }

  if ($act === 'reg_update') {   // change one registration's approval / payment status
    $rid = (int)($_POST['reg_id'] ?? 0);
    $st = in_array($_POST['status'] ?? '', ['Pending', 'Approved'], true) ? $_POST['status'] : null;
    $pay = in_array($_POST['payment_status'] ?? '', ['Unpaid', 'Paid', 'Refunded'], true) ? $_POST['payment_status'] : null;
    if ($st && $pay) {
      db_run('UPDATE registrations SET status=?, payment_status=?, payment_amount=IF(?="Paid", amount_due, 0) WHERE id=? AND user_id=?', [$st, $pay, $pay, $rid, $id]);
      flash('success', 'Registration updated.');
    }
    redirect('admin_participants.php?view=' . $id);
  }
  redirect('admin_participants.php');
}

$menu = [['Dashboard','bi-grid','dashboard.php'],
['Events',           'bi-calendar3',  'admin_events.php'],
['Participants','bi-people','admin_participants.php',true],['Student letters','bi-mortarboard','admin_waivers.php'],
['Check-in',         'bi-upc-scan',   'checkin.php'],
['Events Summary',    'bi-calendar-event', 'summary.php'],
['Event reports',    'bi-file-earmark-spreadsheet', 'reports.php'],
['My Profile',       'bi-person', 'profile.php'],];
$view = isset($_GET['view']) ? db_row('SELECT * FROM users WHERE id=? AND role="Participant"', [(int)$_GET['view']]) : null;
$edit = isset($_GET['edit']) ? db_row('SELECT * FROM users WHERE id=? AND role="Participant"', [(int)$_GET['edit']]) : null;
render_head('Participants'); ?>
<body><?php render_sidebar($menu, $_SESSION['user']); ?>
<div class="app-main"><?php render_topbar('Admin area','Participants'); ?><main class="content">
<?= flash_render() ?>

<?php if (!empty($_GET['add'])): $old = $_SESSION['add_old'] ?? ['', '', '']; unset($_SESSION['add_old']); ?>
  <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h3 fw-bold mb-0">Add User</h1>
    </div>
  <div class="cardx" style="max-width:640px;height:auto"><form method="post"><?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="mb-3"><label class="form-label">Full name *</label><input class="form-control" name="full_name" required maxlength="100" value="<?= e($old[0]) ?>"></div>
    <div class="mb-3"><label class="form-label">Email *</label><input class="form-control" type="email" name="email" required maxlength="150" value="<?= e($old[1]) ?>"></div>
    <div class="mb-3"><label class="form-label">Contact number</label><input class="form-control" name="phone" maxlength="30" value="<?= e($old[2]) ?>"></div>
    <div class="mb-3"><label class="form-label">Password * <span class="sub">(at least 8 characters)</span></label><input class="form-control" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
    <button class="btn btn-evenza">Save</button> <a class="btn btn-outline-secondary" href="admin_participants.php">Cancel</a>
  </form></div>

<?php elseif ($edit): ?>
  <a href="admin_participants.php?view=<?= (int)$edit['id'] ?>" class="auth-link d-inline-block mb-3">Back to participant</a>
  <h1 class="h3 fw-bold mb-3">Edit participant</h1>
  <div class="cardx" style="max-width:640px;height:auto"><form method="post"><?= csrf_field() ?>
    <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
    <div class="mb-3"><label class="form-label">Full name *</label><input class="form-control" name="full_name" required maxlength="100" value="<?= e($edit['full_name']) ?>"></div>
    <div class="mb-3"><label class="form-label">Email *</label><input class="form-control" type="email" name="email" required maxlength="150" value="<?= e($edit['email']) ?>"></div>
    <div class="mb-3"><label class="form-label">Contact number</label><input class="form-control" name="phone" maxlength="30" value="<?= e($edit['phone'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label">New password <span class="sub">(leave empty to keep the current password)</span></label><input class="form-control" type="password" name="new_password" minlength="8" autocomplete="new-password"></div>
    <button class="btn btn-evenza">Save changes</button> <a class="btn btn-outline-secondary" href="admin_participants.php?view=<?= (int)$edit['id'] ?>">Cancel</a>
  </form></div>

<?php elseif ($view):
  $regs = db_all('SELECT r.id, r.ticket_code, r.status, r.payment_status, r.ticket_name, r.amount_due, r.registered_at, r.certificate_issued_at,
                         e.title, e.event_date, a.status AS attendance, a.checked_in_at
                    FROM registrations r JOIN events e ON e.id=r.event_id LEFT JOIN attendance a ON a.registration_id=r.id
                   WHERE r.user_id=? ORDER BY r.registered_at DESC', [(int)$view['id']]); ?>
  <a href="admin_participants.php" class="auth-link d-inline-block mb-3">Back to all participants</a>
  <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h3 fw-bold mb-0"><?= e($view['full_name']) ?></h1>
    <div class="ms-auto d-flex gap-2">
      <a class="btn btn-evenza btn-icon" href="admin_participants.php?edit=<?= (int)$view['id'] ?>" title="Edit participant" aria-label="Edit participant"><i class="bi bi-pencil"></i></a>
      <form method="post" class="m-0" onsubmit="return confirm('Delete this participant and all their registrations? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><button class="btn btn-outline-danger btn-icon" title="Delete participant" aria-label="Delete participant"><i class="bi bi-trash"></i></button></form>
    </div>
  </div>
  <div class="cardx mb-4" style="height:auto"><div class="d-flex gap-3 align-items-center flex-wrap">
    <?php if ($view['profile_picture']): ?><img src="<?= e($view['profile_picture']) ?>" alt="" style="width:72px;height:72px;border-radius:50%;object-fit:cover"><?php else: ?><div class="avatar" style="width:72px;height:72px;font-size:1.4rem"><?= e(initials($view['full_name'])) ?></div><?php endif; ?>
    <div class="ev-facts">
      <div><span class="k">Full name</span><span class="c">:</span><span class="v"><?= e($view['full_name']) ?></span></div>
      <div><span class="k">Email</span><span class="c">:</span><span class="v"><?= e($view['email']) ?></span></div>
      <div><span class="k">Contact number</span><span class="c">:</span><span class="v"><?= e($view['phone'] ?: 'Not provided') ?></span></div>
      <div><span class="k">Joined</span><span class="c">:</span><span class="v"><?= e(date('j F Y, g:i A', strtotime($view['created_at']))) ?></span></div>
      <div><span class="k">Registrations</span><span class="c">:</span><span class="v"><?= count($regs) ?></span></div>
    </div></div></div>
  <div class="cardx" style="height:auto"><h2 class="card-title">Registrations</h2>
    <?php if (!$regs): ?><div class="sub py-3">This participant has not registered for any event yet.</div><?php else: ?>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Event</th><th>Ticket</th><th>Code</th><th>Attendance</th><th>Status</th><th>Payment</th><th></th></tr></thead><tbody>
    <?php foreach ($regs as $r): ?><tr>
      <td><b><?= e($r['title']) ?></b><div class="sub"><?= e(date('j M Y', strtotime($r['event_date']))) ?></div></td>
      <td><?= e($r['ticket_name'] ?: '—') ?><div class="sub"><?= e(fmt_lkr($r['amount_due'])) ?></div></td>
      <td><code><?= e($r['ticket_code']) ?></code></td>
      <td><?= $r['attendance'] ? e($r['attendance']) . '<div class="sub">' . e(date('j M, g:i A', strtotime($r['checked_in_at']))) . '</div>' : '<span class="sub">Not checked in</span>' ?></td>
      <td><select name="status" form="rf<?= (int)$r['id'] ?>" class="form-select form-select-sm"><?php foreach (['Pending','Approved'] as $o): ?><option <?= $r['status'] === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></td>
      <td><select name="payment_status" form="rf<?= (int)$r['id'] ?>" class="form-select form-select-sm"><?php foreach (['Unpaid','Paid','Refunded'] as $o): ?><option <?= $r['payment_status'] === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></td>
      <td><form method="post" id="rf<?= (int)$r['id'] ?>" class="m-0"><?= csrf_field() ?><input type="hidden" name="action" value="reg_update"><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="reg_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-success btn-icon" title="Save changes" aria-label="Save changes"><i class="bi bi-check-lg"></i></button></form></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<?php else:
  $q = trim($_GET['q'] ?? '');
  $rows = db_all('SELECT u.id, u.full_name, u.email, u.phone, u.created_at, COUNT(r.id) AS regs
                    FROM users u LEFT JOIN registrations r ON r.user_id=u.id
                   WHERE u.role="Participant" AND (?="" OR u.full_name LIKE CONCAT("%",?,"%") OR u.email LIKE CONCAT("%",?,"%") OR u.phone LIKE CONCAT("%",?,"%"))
                   GROUP BY u.id ORDER BY u.full_name', [$q, $q, $q, $q]); ?>
  <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
    <div><h1 class="h3 fw-bold mb-1">Participants</h1><p class="sub mb-0">View, add, edit, update or delete participant details.</p></div>
    <a class="btn btn-evenza ms-auto" href="admin_participants.php?add=1"><i class="bi bi-person-plus me-1"></i>Add participant</a>
  </div>
  <form method="get" class="d-flex gap-2 mb-3" style="max-width:520px"><input class="form-control" type="search" name="q" placeholder="Search by name, email or phone" value="<?= e($q) ?>"><button class="btn btn-evenza">Search</button><?php if ($q !== ''): ?><a class="btn btn-outline-secondary" href="admin_participants.php">Clear</a><?php endif; ?></form>
  <div class="cardx" style="height:auto"><div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Name</th><th>Email</th><th>Contact</th><th>Registrations</th><th>Joined</th><th>Actions</th></tr></thead><tbody>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center sub py-4">No participants found.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?><tr>
      <td class="fw-semibold"><?= e($r['full_name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['phone'] ?: '—') ?></td><td><?= (int)$r['regs'] ?></td><td><?= e(date('j M Y', strtotime($r['created_at']))) ?></td>
      <td class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-secondary btn-icon" href="admin_participants.php?view=<?= (int)$r['id'] ?>" title="View participant" aria-label="View participant"><i class="bi bi-eye"></i></a>
        <a class="btn btn-sm btn-outline-primary btn-icon" href="admin_participants.php?edit=<?= (int)$r['id'] ?>" title="Edit participant" aria-label="Edit participant"><i class="bi bi-pencil"></i></a>
        <form method="post" class="m-0" onsubmit="return confirm('Delete <?= e(addslashes($r['full_name'])) ?> and all their registrations? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger btn-icon" title="Delete participant" aria-label="Delete participant"><i class="bi bi-trash"></i></button></form>
      </td></tr><?php endforeach; ?>
    </tbody></table></div><div class="sub mt-2"><?= count($rows) ?> participant(s)</div></div>
<?php endif; ?>
</main><?php render_footer(); ?></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
