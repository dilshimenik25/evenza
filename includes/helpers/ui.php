<?php
// Small interface pieces: sign-in panel, avatars and menu.

/** Address of a CSS/JS file with its change time, so browsers always load the newest copy. */
function asset(string $path): string {
    return $path . '?v=' . (int) @filemtime(APP_DIR . '/' . $path);
}

/** The left-hand intro panel shared by the sign-in and register pages (so both look the same). */
function auth_hero(): void {
    ?>
<section class="auth-hero" aria-labelledby="heroTitle">
  <img src="assets/images/logo-full-white.png" class="auth-hero-logo" alt="EvenzA">
  <h2 id="heroTitle">Event registration &amp; attendance, made simple.</h2>
  <p class="auth-hero-lead">EvenzA is an all-in-one platform for discovering events, booking your seat and checking in with a QR ticket. Organisers use it to run events and track attendance; participants use it to join, attend and earn certificates.</p>
  <ul class="auth-hero-list">
    <li><i class="bi bi-calendar-check"></i><div><b>Find &amp; register</b><span>Browse upcoming events and book seats in a few clicks.</span></div></li>
    <li><i class="bi bi-qr-code-scan"></i><div><b>QR tickets &amp; fast check-in</b><span>Every seat gets its own QR code, scanned at the door.</span></div></li>
    <li><i class="bi bi-award"></i><div><b>Certificates</b><span>Attend an event and download your certificate afterwards.</span></div></li>
    <li><i class="bi bi-bar-chart-line"></i><div><b>Reports for organisers</b><span>Live registrations, attendance rates and exportable reports.</span></div></li>
  </ul>
</section>
<?php
}

/** The signed-in user's profile picture path (cached in the session; loaded from the DB the first time). */
function user_picture(): ?string {
    if (empty($_SESSION['user'])) {
        return null;
    }
    if (!array_key_exists('picture', $_SESSION['user'])) {
        $r = db_row('SELECT profile_picture FROM users WHERE id = ?', [(int) $_SESSION['user']['id']]);
        $_SESSION['user']['picture'] = $r['profile_picture'] ?? null;
    }
    return $_SESSION['user']['picture'] ?: null;
}

/** Round avatar: the profile picture if there is one, otherwise the initials. */
function avatar_html(array $u): string {
    $pic = user_picture();
    if ($pic) {
        return '<div class="avatar"><img src="' . e($pic) . '" alt=""></div>';
    }
    return '<div class="avatar">' . e($u['initials'] ?? '') . '</div>';
}

/** Receipt number as shown to people: older records stored a "SIM-" prefix, which is hidden. */
function receipt_no(?string $ref): string {
    return preg_replace('/^SIM-/i', '', (string) $ref);
}
/** Avatar for ANY user (e.g. admin lists): their uploaded photo if there is one, otherwise initials. */
function avatar_for(string $name, ?string $pic, string $cls = 'avatar', string $style = ''): string {
    $st = $style !== '' ? ' style="' . e($style) . '"' : '';
    $ini = e(initials($name));
    if ($pic) {
        return '<div class="' .
            e($cls) .
            ' has-img"' .
            $st .
            '><img src="' .
            e($pic) .
            '" alt="" loading="lazy" onerror="this.remove();this.parentNode&&(this.parentNode.textContent=\'' .
            $ini .
            '\')"></div>';
    }
    return '<div class="' . e($cls) . '"' . $st . '>' . $ini . '</div>';
}

/** The left-hand navigation for a role, with $active (a file name such as 'participant/browse_events.php') highlighted. */
function role_menu(string $role, string $active = ''): array {
    $items =
        $role === 'Administrator'
            ? [
                ['Dashboard', 'bi-grid', 'admin/dashboard.php'],
                ['Events', 'bi-calendar3', 'admin/events.php'],
                ['Participants', 'bi-people', 'admin/participants.php'],
                ['Student letters', 'bi-mortarboard', 'admin/student_letters.php'],
                ['Check-in', 'bi-upc-scan', 'admin/checkin.php'],
                ['Events Summary', 'bi-calendar-event', 'admin/summary.php'],
                ['Event reports', 'bi-file-earmark-spreadsheet', 'admin/reports.php'],
                ['Certificates', 'bi-award', 'admin/certificates.php'],
                ['My Profile', 'bi-person', 'profile.php'],
            ]
            : [
                ['Dashboard', 'bi-grid', 'participant/dashboard.php'],
                ['Browse Events', 'bi-calendar3', 'participant/browse_events.php'],
                ['My Tickets', 'bi-ticket-perforated', 'participant/my_tickets.php'],
                ['Certificates', 'bi-award', 'participant/certificates.php'],
                ['My Profile', 'bi-person', 'profile.php'],
            ];
    foreach ($items as &$i) {
        if ($i[2] === $active) {
            $i[3] = true;
        }
    }
    return $items;
}
