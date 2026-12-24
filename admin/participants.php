<?php
// ADMIN page: see all participants, view their details and registrations, edit, update and delete.
require __DIR__ . '/../includes/auth.php';
require_role(['Administrator']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Try again.');
        redirect('admin/participants.php');
    }
    $act = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($act === 'create') {
        // admin adds a new participant account
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
        $pass = $_POST['password'] ?? '';
        $err = '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $err = 'Enter the full name (2–100 characters).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Enter a valid email address.';
        } elseif ($perr = phone_error($phone)) {
            $err = $perr;
        } elseif (strlen($pass) < 8) {
            $err = 'Password must be at least 8 characters.';
        }
        if ($err) {
            $_SESSION['add_old'] = [$name, $email, $phone];
            flash('danger', $err);
            redirect('admin/participants.php?add=1');
        }
        try {
            db_run(
                'INSERT INTO users (full_name, email, password_hash, role, phone) VALUES (?, ?, ?, "Participant", ?)',
                [$name, $email, password_hash($pass, PASSWORD_DEFAULT), $phone],
            );
            unset($_SESSION['add_old']);
            flash('success', 'Participant added. Share the email and password with them so they can sign in.');
            redirect('admin/participants.php?view=' . (int) db()->lastInsertId());
        } catch (PDOException $ex) {
            $_SESSION['add_old'] = [$name, $email, $phone];
            flash(
                'danger',
                $ex->getCode() === '23000' ? 'That email is already registered.' : 'Could not save. Please try again.',
            );
            redirect('admin/participants.php?add=1');
        }
    }
    $person = db_row('SELECT id, profile_picture FROM users WHERE id=? AND role="Participant"', [$id]);
    if (!$person) {
        flash('danger', 'Participant not found.');
        redirect('admin/participants.php');
    }

    if ($act === 'delete') {
        db_run('DELETE FROM users WHERE id=? AND role="Participant"', [$id]); // registrations + attendance are removed too
        if ($person['profile_picture'] && strpos($person['profile_picture'], 'uploads/profiles/') === 0) {
            @unlink(APP_DIR . '/' . $person['profile_picture']);
        }
        flash('success', 'Participant deleted together with their registrations.');
        redirect('admin/participants.php');
    }

    if ($act === 'save') {
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
        $pass = $_POST['new_password'] ?? '';
        $err = '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $err = 'Enter the full name (2–100 characters).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Enter a valid email address.';
        } elseif ($perr = phone_error($phone)) {
            $err = $perr;
        } elseif ($pass !== '' && strlen($pass) < 8) {
            $err = 'New password must be at least 8 characters.';
        }
        if ($err) {
            flash('danger', $err);
            redirect('admin/participants.php?edit=' . $id);
        }
        try {
            db_run('UPDATE users SET full_name=?, email=?, phone=? WHERE id=?', [$name, $email, $phone, $id]);
            if ($pass !== '') {
                db_run('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
            }
            flash('success', 'Participant details updated.');
        } catch (PDOException $ex) {
            flash(
                'danger',
                $ex->getCode() === '23000'
                    ? 'That email belongs to another account.'
                    : 'Could not save. Please try again.',
            );
            redirect('admin/participants.php?edit=' . $id);
        }
        redirect('admin/participants.php?view=' . $id);
    }

    if ($act === 'reg_update') {
        // change one registration's approval / payment status
        $rid = (int) ($_POST['reg_id'] ?? 0);
        $st = in_array($_POST['status'] ?? '', ['Pending', 'Approved'], true) ? $_POST['status'] : null;
        $pay = in_array($_POST['payment_status'] ?? '', ['Unpaid', 'Paid', 'Refunded'], true)
            ? $_POST['payment_status']
            : null;
        if ($st && $pay) {
            db_run(
                'UPDATE registrations SET status=?, payment_status=?, payment_amount=IF(?="Paid", amount_due, 0) WHERE id=? AND user_id=?',
                [$st, $pay, $pay, $rid, $id],
            );
            flash('success', 'Registration updated.');
        }
        redirect('admin/participants.php?view=' . $id);
    }
    redirect('admin/participants.php');
}

$menu = [
    ['Dashboard', 'bi-grid', 'admin/dashboard.php'],
    ['Events', 'bi-calendar3', 'admin/events.php'],
    ['Participants', 'bi-people', 'admin/participants.php', true],
    ['Student letters', 'bi-mortarboard', 'admin/student_letters.php'],
    ['Check-in', 'bi-upc-scan', 'admin/checkin.php'],
    ['Events Summary', 'bi-calendar-event', 'admin/summary.php'],
    ['Event reports', 'bi-file-earmark-spreadsheet', 'admin/reports.php'],
    ['My Profile', 'bi-person', 'profile.php'],
];
$view = isset($_GET['view'])
    ? db_row('SELECT * FROM users WHERE id=? AND role="Participant"', [(int) $_GET['view']])
    : null;
$edit = isset($_GET['edit'])
    ? db_row('SELECT * FROM users WHERE id=? AND role="Participant"', [(int) $_GET['edit']])
    : null;
$pageTitle = 'Participants';
$layout = 'app';
$topbarLabel = 'Admin area';
$topbarTitle = 'Participants';
require __DIR__ . '/../includes/header.php';
?>
<?php if (!empty($_GET['add'])):

$old = $_SESSION['add_old'] ?? ['', '', ''];
unset($_SESSION['add_old']);
?>
<div class="page-head">
    <div class="ph-text">
        <h1>Add participant</h1>
        <p>Create an account for a participant. They can sign in with this email and password.</p>
    </div>
    <div class="ph-actions"><a class="btn btn-outline-secondary" href="admin/participants.php">Cancel</a></div>
</div>
<form method="post" class="row g-3" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="col-lg-8">
        <div class="fsec h-100">
            <div class="fsec-h">
                <span class="n">1</span>
                <h3>Personal details<small>Name, email and a 10-digit phone number</small></h3>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Full name *</label><input class="form-control" name="full_name" required maxlength="100" placeholder="e.g. Kasun Perera" value="<?= e($old[0]) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Contact number *</label><input class="form-control" type="tel" name="phone" required inputmode="numeric" pattern="[0-9]{10}" minlength="10" maxlength="10" title="Exactly 10 digits" placeholder="10 digits, e.g. 0771234567" data-phone value="<?= e($old[2]) ?>">
                    <div class="digits" data-count>0 / 10 digits</div>
                </div>
                <div class="col-12">
                    <label class="form-label">Email *</label><input class="form-control" type="email" name="email" required maxlength="150" placeholder="name@example.com" value="<?= e($old[1]) ?>">
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="fsec h-100">
            <div class="fsec-h">
                <span class="n">2</span>
                <h3>Sign-in<small>First password</small></h3>
            </div>
            <label class="form-label">Password * <span class="sub">(min 8 characters)</span></label>
            <div class="pw-wrap">
                <input class="form-control" type="password" id="newPw" name="password" required minlength="8" autocomplete="new-password"><button type="button" class="pw-toggle" data-eye="newPw" aria-label="Show password">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="actionbar">
            <div class="hint">The participant can change the password later from My Profile.</div>
            <a class="btn btn-outline-secondary" href="admin/participants.php">Cancel</a><button class="btn btn-evenza"><i class="bi bi-person-plus"></i>Save participant</button>
        </div>
    </div>
</form>
<?php elseif ($edit): ?>
    <div class="page-head">
        <div class="ph-text">
            <h1>Edit participant</h1>
            <p><?= e($edit['full_name']) ?> · <?= e($edit['email']) ?></p>
        </div>
        <div class="ph-actions">
            <a class="btn btn-outline-secondary" href="admin/participants.php?view=<?= (int) $edit['id'] ?>">
                Back to participant
            </a>
        </div>
    </div>
    <form method="post" class="row g-3" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
        <div class="col-lg-8">
            <div class="fsec h-100">
                <div class="fsec-h">
                    <span class="n">1</span>
                    <h3>Personal details<small>Update the name, email or phone</small></h3>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Full name *</label><input class="form-control" name="full_name" required maxlength="100" value="<?= e($edit['full_name']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Contact number *</label><input class="form-control" type="tel" name="phone" required inputmode="numeric" pattern="[0-9]{10}" minlength="10" maxlength="10" title="Exactly 10 digits" placeholder="10 digits" data-phone value="<?= e($edit['phone'] ?? '') ?>">
                        <div class="digits" data-count>0 / 10 digits</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Email *</label><input class="form-control" type="email" name="email" required maxlength="150" value="<?= e($edit['email']) ?>">
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="fsec h-100">
                <div class="fsec-h">
                    <span class="n">2</span>
                    <h3>Password<small>Optional reset</small></h3>
                </div>
                <label class="form-label">
                    New password
                    <span class="sub">(leave empty to keep the current one)</span>
                </label>
                <div class="pw-wrap">
                    <input class="form-control" type="password" id="editPw" name="new_password" minlength="8" autocomplete="new-password"><button type="button" class="pw-toggle" data-eye="editPw" aria-label="Show password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="actionbar">
                <div class="hint">Changes apply immediately.</div>
                <a class="btn btn-outline-secondary" href="admin/participants.php?view=<?= (int) $edit['id'] ?>">
                    Cancel
                </a><button class="btn btn-evenza"><i class="bi bi-check2-circle"></i>Save changes</button>
            </div>
        </div>
    </form>
<?php elseif ($view):
$regs = db_all(
    'SELECT r.id, r.ticket_code, r.status, r.payment_status, r.ticket_name, r.amount_due, r.registered_at, r.certificate_issued_at,
                     e.title, e.event_date, a.status AS attendance, a.checked_in_at
                FROM registrations r JOIN events e ON e.id=r.event_id LEFT JOIN attendance a ON a.registration_id=r.id
               WHERE r.user_id=? AND e.deleted_at IS NULL ORDER BY r.registered_at DESC',
    [(int) $view['id']],
); ?>
<?php
$nAtt = 0;
$nCert = 0;
foreach ($regs as $x) {
    if ($x['attendance']) {
        $nAtt++;
    }
    if ($x['certificate_issued_at']) {
        $nCert++;
    }
}
?>
<a href="admin/participants.php" class="auth-link d-inline-block mb-3">Back to all participants</a>
<div class="prof-hero">
    <div class="prof-avatar" style="cursor:default">
        <span id="avTxt" <?= $view['profile_picture'] ? 'hidden' : '' ?>><?= e(initials($view['full_name'])) ?></span>
        <img alt="" <?= $view['profile_picture'] ? 'src="' . e($view['profile_picture']) . '"' : 'hidden' ?> onerror="this.hidden=true;this.removeAttribute('src');document.getElementById('avTxt').hidden=false;">
    </div>
    <div style="z-index:1;position:relative">
        <h2><?= e($view['full_name']) ?></h2>
        <div class="meta"><i class="bi bi-envelope me-1"></i><?= e($view['email']) ?></div>
        <div class="meta">
            <i class="bi bi-telephone me-1"></i><?= e($view['phone'] ?: 'No phone number') ?>
            · Joined
            <?= e(date('j M Y', strtotime($view['created_at']))) ?>
        </div>
    </div>
    <div class="prof-stats">
        <div><b><?= count($regs) ?></b><small>Seats</small></div>
        <div><b><?= $nAtt ?></b><small>Attended</small></div>
        <div><b><?= $nCert ?></b><small>Certificates</small></div>
    </div>
</div>
<div class="btn-group-ev mb-4">
    <a class="btn btn-evenza" href="admin/participants.php?edit=<?= (int) $view['id'] ?>">
        <i class="bi bi-pencil"></i>Edit participant
    </a>
    <a class="btn btn-outline-secondary" href="admin/certificates.php?q=<?= urlencode($view['email']) ?>">
        <i class="bi bi-award"></i>Their certificates
    </a>
    <form method="post" class="m-0" onsubmit="return confirm('Delete this participant and all their registrations? This cannot be undone.')">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $view['id'] ?>"><button class="btn btn-outline-danger"><i class="bi bi-trash"></i>Delete</button>
    </form>
</div>
<div class="cardx h-auto">
    <h2 class="card-title mb-3">Registrations</h2>
    <?php if (!$regs): ?>
        <div class="sub py-3">This participant has not registered for any event yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Ticket</th>
                        <th>Code</th>
                        <th>Attendance</th>
                        <th>Certificate</th>
                        <th>Status</th>
                        <th>Payment</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($regs as $r): ?>
                        <tr>
                            <td>
                                <b><?= e($r['title']) ?></b>
                                <div class="sub"><?= e(date('j M Y', strtotime($r['event_date']))) ?></div>
                            </td>
                            <td>
                                <?= e($r['ticket_name'] ?: '?') ?>
                                <div class="sub"><?= e(fmt_lkr($r['amount_due'])) ?></div>
                            </td>
                            <td><span class="code"><?= e($r['ticket_code']) ?></span></td>
                            <td>
                                <?= $r['attendance'] ? '<span class="pill ' . e($r['attendance']) . '">' . e($r['attendance']) . '</span><div class="sub">' . e(date('j M, g:i A', strtotime($r['checked_in_at']))) . '</div>' : '<span class="sub">Not checked in</span>' ?>
                            </td>
                            <td>
                                <?php if ($r['certificate_issued_at']): ?>
                                    <span class="pill Approved">Issued</span>
                                    <div class="sub">
                                        <a class="auth-link" href="certificate.php?code=<?= rawurlencode($r['ticket_code']) ?>" target="_blank" rel="noopener">
                                            View
                                        </a>
                                    </div>
                                <?php elseif ($r['attendance']): ?>
                                    <span class="pill Pending">Not issued</span>
                                <?php else: ?>
                                    <span class="sub">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <select name="status" form="rf<?= (int) $r['id'] ?>" class="form-select form-select-sm">
                                    <?php foreach (['Pending', 'Approved'] as $o): ?>
                                        <option <?= $r['status'] === $o ? 'selected' : '' ?>><?= $o ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select name="payment_status" form="rf<?= (int) $r['id'] ?>" class="form-select form-select-sm">
                                    <?php foreach (['Unpaid', 'Paid', 'Refunded'] as $o): ?>
                                        <option <?= $r['payment_status'] === $o ? 'selected' : '' ?>><?= $o ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <form method="post" id="rf<?= (int) $r['id'] ?>" class="m-0">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="reg_update"><input type="hidden" name="id" value="<?= (int) $view['id'] ?>"><input type="hidden" name="reg_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-success btn-icon" title="Save changes" aria-label="Save changes">
                                        <i class="bi bi-check-lg"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php
else:

    $q = trim($_GET['q'] ?? '');
    $rows = db_all(
        'SELECT u.id, u.full_name, u.email, u.phone, u.profile_picture, u.created_at, COUNT(r.id) AS regs
                    FROM users u LEFT JOIN registrations r ON r.user_id=u.id
                   WHERE u.role="Participant" AND (?="" OR u.full_name LIKE CONCAT("%",?,"%") OR u.email LIKE CONCAT("%",?,"%") OR u.phone LIKE CONCAT("%",?,"%"))
                   GROUP BY u.id ORDER BY u.created_at DESC, u.id DESC',
        [$q, $q, $q, $q],
    );
    ?>
<div class="page-head">
    <div class="ph-text">
        <h1>Participants</h1>
        <p>View, add, edit or delete participant details.</p>
    </div>
    <div class="ph-actions">
        <a class="btn btn-evenza" href="admin/participants.php?add=1">
            <i class="bi bi-person-plus"></i>Add participant
        </a>
    </div>
</div>
<div class="cardx h-auto">
    <form method="get" class="d-flex flex-wrap gap-2 filter-panel">
        <div class="search flex-grow-1" style="min-width:240px">
            <i class="bi bi-search"></i><input type="search" name="q" placeholder="Search by name, email or phone" value="<?= e($q) ?>">
        </div>
        <button class="btn btn-evenza"><i class="bi bi-search"></i>Search</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn-outline-secondary" href="admin/participants.php">Clear</a>
        <?php endif; ?>
    </form>
    <div class="sub mb-2">Showing <b><?= count($rows) ?></b> participant<?= count($rows) === 1 ? '' : 's' ?>.</div>
    <div class="table-responsive">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Contact</th>
                    <th>Registrations</th>
                    <th>Joined</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="5" class="text-center sub py-4">No participants found.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <?= avatar_for($r['full_name'], $r['profile_picture'], 'avatar', 'width:40px;height:40px;font-size:.9rem;flex:none') ?>
                                <div>
                                    <a class="link-ev fw-semibold" href="admin/participants.php?view=<?= (int) $r['id'] ?>">
                                        <?= e($r['full_name']) ?>
                                    </a>
                                    <div class="sub"><?= e($r['email']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= e($r['phone'] ?: '—') ?></td>
                        <td><span class="pill Upcoming"><?= (int) $r['regs'] ?></span></td>
                        <td><?= e(date('j M Y', strtotime($r['created_at']))) ?></td>
                        <td>
                            <div class="row-actions">
                                <a class="btn btn-sm btn-outline-secondary btn-icon" href="admin/participants.php?view=<?= (int) $r['id'] ?>" title="View participant" aria-label="View participant">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a class="btn btn-sm btn-outline-primary btn-icon" href="admin/participants.php?edit=<?= (int) $r['id'] ?>" title="Edit participant" aria-label="Edit participant">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="m-0" onsubmit="return confirm('Delete <?= e(addslashes($r['full_name'])) ?> and all their registrations? This cannot be undone.')">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-danger btn-icon" title="Delete participant" aria-label="Delete participant">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
endif; ?>
<?php
$pageScripts = ['assets/js/auth.js', 'assets/js/participant-list.js'];
require __DIR__ . '/../includes/footer.php';
