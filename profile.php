<?php
require __DIR__ . '/includes/auth.php';
require_role(['Participant', 'Administrator']);
$uid = (int) $_SESSION['user']['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Try again.');
        redirect('profile.php');
    }
    if (($_POST['action'] ?? '') === 'password') {
        $cur = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['new'] ?? '');
        $conf = (string) ($_POST['confirm'] ?? '');
        $hash = db_val('SELECT password_hash FROM users WHERE id=?', [$uid]);
        if (!$hash || !password_verify($cur, $hash)) {
            flash('danger', 'Your current password is not correct.');
        } elseif (strlen($new) < 8) {
            flash('danger', 'The new password must be at least 8 characters.');
        } elseif ($new !== $conf) {
            flash('danger', 'The new password and the confirmation do not match.');
        } elseif (password_verify($new, $hash)) {
            flash('warning', 'Choose a password different from the current one.');
        } else {
            db_run('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            flash('success', 'Password changed. Use the new password next time you sign in.');
        }
        redirect('profile.php#security');
    }
    $name = trim($_POST['full_name'] ?? '');
    $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
    if ($name === '') {
        flash('danger', 'Full name is required.');
        redirect('profile.php');
    }
    if ($perr = phone_error($phone)) {
        flash('danger', $perr);
        redirect('profile.php');
    }
    $pic = null;
    if (!empty($_FILES['profile_picture']['name']) && is_uploaded_file($_FILES['profile_picture']['tmp_name'])) {
        $info = getimagesize($_FILES['profile_picture']['tmp_name']);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($info && isset($allowed[$info['mime']]) && $_FILES['profile_picture']['size'] <= 2 * 1024 * 1024) {
            if (!is_dir(APP_DIR . '/uploads/profiles')) {
                mkdir(APP_DIR . '/uploads/profiles', 0755, true);
            }
            $pic = 'uploads/profiles/user_' . $uid . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$info['mime']];
            move_uploaded_file($_FILES['profile_picture']['tmp_name'], APP_DIR . '/' . $pic);
        } else {
            flash('danger', 'Use a JPG, PNG or WEBP image up to 2 MB.');
            redirect('profile.php');
        }
    }
    if ($pic) {
        db_run('UPDATE users SET full_name=?, phone=?, profile_picture=? WHERE id=?', [$name, $phone, $pic, $uid]);
    } else {
        db_run('UPDATE users SET full_name=?, phone=? WHERE id=?', [$name, $phone, $uid]);
    }
    if ($pic) {
        $_SESSION['user']['picture'] = $pic;
    }
    $_SESSION['user']['name'] = $name;
    $_SESSION['user']['initials'] = initials($name);
    flash('success', 'Profile updated.');
    redirect('profile.php');
}
$profile = db_row('SELECT full_name,email,phone,profile_picture,created_at FROM users WHERE id=?', [$uid]);
$isAdmin = $_SESSION['user']['role'] === 'Administrator';
if ($isAdmin) {
    $stats = [
        [(int) db_val('SELECT COUNT(*) FROM events WHERE deleted_at IS NULL'), 'Events'],
        [(int) db_val('SELECT COUNT(DISTINCT user_id) FROM registrations'), 'Participants'],
        [(int) db_val('SELECT COUNT(*) FROM attendance'), 'Check-ins'],
    ];
} else {
    $stats = [
        [
            (int) db_val(
                'SELECT COUNT(DISTINCT COALESCE(r.booking_ref,r.ticket_code)) FROM registrations r JOIN events e ON e.id=r.event_id WHERE r.user_id=? AND e.deleted_at IS NULL',
                [$uid],
            ),
            'Bookings',
        ],
        [
            (int) db_val(
                'SELECT COUNT(*) FROM attendance a JOIN registrations r ON r.id=a.registration_id WHERE r.user_id=?',
                [$uid],
            ),
            'Attended',
        ],
        [
            (int) db_val('SELECT COUNT(*) FROM registrations WHERE user_id=? AND certificate_issued_at IS NOT NULL', [
                $uid,
            ]),
            'Certificates',
        ],
    ];
}
$role = $_SESSION['user']['role'];
$pageTitle = 'My Profile';
$layout = 'app';
$topbarLabel = $isAdmin ? 'Admin area' : 'Participant area';
$topbarTitle = 'My profile';
require __DIR__ . '/includes/header.php';
?>
<form method="post" enctype="multipart/form-data" id="profForm" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="profile">
    <div class="prof-hero">
        <label class="prof-avatar" for="picInput" tabindex="0" title="Click to change your photo">
            <span id="avTxt" <?= $profile['profile_picture'] ? 'hidden' : '' ?>>
                <?= e($_SESSION['user']['initials'] ?? '') ?>
            </span>
            <img id="avImg" alt="" <?= $profile['profile_picture'] ? 'src="' . e($profile['profile_picture']) . '"' : 'hidden' ?> onerror="this.hidden=true;this.removeAttribute('src');var t=document.getElementById('avTxt');if(t)t.hidden=false;">
            <span class="cam"><i class="bi bi-camera-fill"></i> Change</span>
        </label>
        <input type="file" id="picInput" name="profile_picture" accept="image/jpeg,image/png,image/webp" hidden>
        <div style="z-index:1;position:relative">
            <h2 id="heroName"><?= e($profile['full_name']) ?></h2>
            <div class="meta">
                <i class="bi bi-envelope me-1"></i><?= e($profile['email']) ?>
                ·
                <span class="pill Approved" style="background:rgba(255,255,255,.22);color:#fff"><?= e($role) ?></span>
            </div>
            <div class="meta small mt-1">
                Member since
                <?= e(date('M Y', strtotime($profile['created_at'] ?? 'now'))) ?>
            </div>
        </div>
        <div class="prof-stats">
            <?php foreach ($stats as $st): ?>
                <div><b><?= $st[0] ?></b><small><?= e($st[1]) ?></small></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="prof-tabs" role="tablist">
        <button type="button" class="on" data-tab="details" role="tab">
            <i class="bi bi-person-lines-fill"></i>Personal details
        </button>
        <button type="button" data-tab="security" role="tab">
            <i class="bi bi-shield-lock"></i>Password &amp; security
        </button>
    </div>
    <div class="prof-pane" id="pane-details">
        <div class="cardx h-auto">
            <div class="row g-4">
                <div class="col-lg-8">
                    <h2 class="h5 fw-bold mb-3"><i class="bi bi-person-lines-fill me-2"></i>Personal details</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="pfName">Full name *</label><input class="form-control" id="pfName" name="full_name" required maxlength="100" value="<?= e($profile['full_name']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pfPhone">Phone number *</label>
                            <input class="form-control" id="pfPhone" type="tel" name="phone" required inputmode="numeric" pattern="[0-9]{10}" minlength="10" maxlength="10" title="Exactly 10 digits" placeholder="10 digits, e.g. 0771234567" data-phone value="<?= e($profile['phone'] ?? '') ?>">
                            <div class="digits" id="phoneCount">0 / 10 digits</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="pfEmail">Email</label><input class="form-control" id="pfEmail" value="<?= e($profile['email']) ?>" disabled>
                            <div class="sub mt-1">
                                <i class="bi bi-lock me-1"></i>Your email is your sign-in name and cannot be changed here.
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="type-hint">
                                <i class="bi bi-camera me-1"></i>Tip: click your round photo at the top to choose a new picture (JPG, PNG or WEBP, max 2 MB). The preview shows instantly; press
                                <b>Save changes</b>
                                to keep it.
                            </div>
                        </div>
                    </div>
                    <div class="btn-group-ev mt-4">
                        <button class="btn btn-evenza" type="submit" id="saveBtn" disabled>
                            <i class="bi bi-check2-circle"></i>Save changes
                        </button>
                        <button class="btn btn-outline-secondary" type="button" id="resetBtn" hidden>
                            <i class="bi bi-arrow-counterclockwise"></i>Undo
                        </button>
                        <span class="sub" id="dirtyNote">No changes yet.</span>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="prof-info">
                        <div class="it">
                            <i class="bi bi-person-badge"></i>
                            <div><small>Role</small><b><?= e($role) ?></b></div>
                        </div>
                        <div class="it">
                            <i class="bi bi-envelope"></i>
                            <div><small>Email</small><b><?= e($profile['email']) ?></b></div>
                        </div>
                        <div class="it">
                            <i class="bi bi-telephone"></i>
                            <div><small>Phone</small><b><?= e($profile['phone'] ?: 'Not added yet') ?></b></div>
                        </div>
                        <div class="it">
                            <i class="bi bi-calendar-check"></i>
                            <div>
                                <small>Member since</small><b><?= e(date('j M Y', strtotime($profile['created_at'] ?? 'now'))) ?></b>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
<div class="prof-pane" id="pane-security" hidden>
    <div class="cardx h-auto">
        <div class="row g-4">
            <div class="col-lg-8">
                <h2 class="h5 fw-bold mb-3"><i class="bi bi-key me-2"></i>Change password</h2>
                <form method="post" autocomplete="off">
                    <?= csrf_field() ?><input type="hidden" name="action" value="password">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="pwCur">Current password</label>
                            <div class="pw-wrap">
                                <input class="form-control" type="password" id="pwCur" name="current" required autocomplete="current-password"><button type="button" class="pw-toggle" data-eye="pwCur" aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pwNew">New password</label>
                            <div class="pw-wrap">
                                <input class="form-control" type="password" id="pwNew" name="new" minlength="8" required autocomplete="new-password"><button type="button" class="pw-toggle" data-eye="pwNew" aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="pw-meter"><span id="pwBar"></span></div>
                            <div class="sub mt-1" id="pwTxt">At least 8 characters.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pwCon">Confirm new password</label>
                            <div class="pw-wrap">
                                <input class="form-control" type="password" id="pwCon" name="confirm" minlength="8" required autocomplete="new-password"><button type="button" class="pw-toggle" data-eye="pwCon" aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="sub mt-1" id="pwMatch"></div>
                        </div>
                    </div>
                    <button class="btn btn-evenza mt-4" type="submit">
                        <i class="bi bi-shield-check"></i>Update password
                    </button>
                </form>
            </div>
            <div class="col-lg-4">
                <div class="prof-info">
                    <div class="it">
                        <i class="bi bi-ruler"></i>
                        <div><small>Length</small><b>At least 8 characters</b></div>
                    </div>
                    <div class="it">
                        <i class="bi bi-type"></i>
                        <div><small>Mix it up</small><b>Upper and lower case letters</b></div>
                    </div>
                    <div class="it">
                        <i class="bi bi-123"></i>
                        <div><small>Add</small><b>Numbers and a symbol</b></div>
                    </div>
                    <div class="it">
                        <i class="bi bi-shield-lock"></i>
                        <div><small>Keep safe</small><b>Never share your password</b></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
$pageScripts = ['assets/js/auth.js', 'assets/js/profile.js'];
require __DIR__ . '/includes/footer.php';
