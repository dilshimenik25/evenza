<?php
// QR check-in at the door.

/* ===================== QR CHECK-IN (used by admin/checkin.php and the dashboard) ===================== */

/**
 * Check a ticket in. ONE QR code covers a whole booking (for example 10 seats), so one scan admits the group.
 * $raw   = what the QR code / keyboard gave us (the 10-character ticket code of the booking).
 * $admit = optional: admit only this many seats now (the rest can arrive and be scanned again later). 0 = all remaining seats.
 * $eventId > 0 means "this door is for ONE event": tickets of other events are refused.
 * Returns ['ok'=>bool, 'level'=>success|info|warning|danger, 'msg'=>string, 'who','event','ticket','time','status','seats'].
 */
function checkin_ticket(string $raw, int $eventId = 0, int $admit = 0): array {
    $raw = trim($raw);
    if ($raw === '') {
        return ['ok' => false, 'level' => 'danger', 'msg' => 'Scan a QR code or type its code first.'];
    }
    if (preg_match('~^https?://~i', $raw)) {
        return [
            'ok' => false,
            'level' => 'danger',
            'msg' => 'That is an event QR code, not a booking QR code. Scan the participant’s booking QR code.',
        ];
    }
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));

    $r = db_row(
        'SELECT r.id, r.user_id, r.status, r.payment_status, r.ticket_name, r.event_id, COALESCE(r.booking_ref, r.ticket_code) AS ref,
                      e.title, e.event_date, e.end_date, e.start_time, e.deleted_at, u.full_name
                 FROM registrations r
                 JOIN events e ON e.id = r.event_id
                 JOIN users  u ON u.id = r.user_id
                WHERE r.ticket_code = ?',
        [$code],
    );
    if (!$r) {
        return ['ok' => false, 'level' => 'danger', 'msg' => 'QR code not found. This code is not registered.'];
    }
    if (!empty($r['deleted_at'])) {
        return ['ok' => false, 'level' => 'danger', 'msg' => 'This event has been removed. The QR code is not valid.'];
    }

    // Every approved seat of the same booking (same person, same event, same booking reference).
    $seats = db_all(
        'SELECT r.id, a.checked_in_at, a.status AS att
                     FROM registrations r LEFT JOIN attendance a ON a.registration_id = r.id
                    WHERE r.event_id = ? AND r.user_id = ? AND COALESCE(r.booking_ref, r.ticket_code) = ? AND r.status = "Approved"
                    ORDER BY r.id',
        [(int) $r['event_id'], (int) $r['user_id'], $r['ref']],
    );
    $total = count($seats);
    $todo = array_values(array_filter($seats, fn($x) => $x['checked_in_at'] === null));
    $in = $total - count($todo);
    $who = $r['full_name'] . ($total > 1 ? ' · ' . $total . ' seats' : '');
    $base = ['who' => $who, 'event' => $r['title'], 'ticket' => (string) ($r['ticket_name'] ?? ''), 'seats' => 0];

    if ($eventId && (int) $r['event_id'] !== $eventId) {
        return $base + [
            'ok' => false,
            'level' => 'danger',
            'msg' => 'Wrong event. This QR code is for “' . $r['title'] . '”.',
        ];
    }
    if ($r['status'] !== 'Approved' || $total === 0) {
        return $base + [
            'ok' => false,
            'level' => 'warning',
            'msg' => $r['full_name'] . ' is not approved yet (payment / approval pending).',
        ];
    }
    if (!ev_is_today($r)) {
        return $base + [
            'ok' => false,
            'level' => 'warning',
            'msg' => 'This QR code is for ' . ev_dates($r) . ', not today.',
        ];
    }
    if (!$todo) {
        $first = $seats[0]['checked_in_at'];
        return $base + [
            'ok' => false,
            'level' => 'info',
            'time' => date('g:i A', strtotime($first)),
            'status' => $seats[0]['att'],
            'msg' =>
                ($total > 1 ? 'All ' . $total . ' seats were' : 'Already') .
                ' checked in at ' .
                date('g:i A', strtotime($first)) .
                '.',
        ];
    }

    $n = $admit > 0 ? min($admit, count($todo)) : count($todo); // seats to admit now
    $late = time() > strtotime(date('Y-m-d') . ' ' . $r['start_time']) + 15 * 60; // more than 15 minutes after the start = Late
    $done = 0;
    try {
        foreach (array_slice($todo, 0, $n) as $x) {
            try {
                db_run('INSERT INTO attendance (registration_id, checked_in_at, status) VALUES (?, NOW(), ?)', [
                    $x['id'],
                    $late ? 'Late' : 'Present',
                ]);
                $done++;
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') {
                    throw $ex;
                }
            } // two scans at once: that seat is already in
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        return $base + ['ok' => false, 'level' => 'danger', 'msg' => 'Database error. Please try again.'];
    }
    if ($done === 0) {
        return $base + ['ok' => false, 'level' => 'info', 'msg' => 'Already checked in.'];
    }
    $left = count($todo) - $done;
    $msg =
        $r['full_name'] .
        ' checked in' .
        ($total > 1 ? ': ' . $done . ' of ' . $total . ' seats' : '') .
        ($late ? ' (late)' : '') .
        '.' .
        ($left > 0 ? ' ' . $left . ' seat(s) still to arrive. Scan again when they come.' : '');
    return ['seats' => $done] +
        $base + [
            'ok' => true,
            'level' => $late ? 'warning' : 'success',
            'status' => $late ? 'Late' : 'Present',
            'time' => date('g:i A'),
            'msg' => $msg,
        ];
}

/** Numbers + lists for the check-in screen. $eventId 0 = every event happening today. Numbers count SEATS; lists show one row per booking. */
function checkin_feed(int $eventId = 0): array {
    $w =
        ($eventId ? 'r.event_id = ?' : 'CURDATE() BETWEEN e.event_date AND COALESCE(e.end_date, e.event_date)') .
        ' AND e.deleted_at IS NULL';
    $p = $eventId ? [$eventId] : [];
    $from =
        'FROM registrations r JOIN events e ON e.id = r.event_id JOIN users u ON u.id = r.user_id LEFT JOIN attendance a ON a.registration_id = r.id';
    $bk = 'r.event_id, r.user_id, COALESCE(r.booking_ref, r.ticket_code)';

    $row =
        db_row(
            "SELECT SUM(r.status = 'Approved') AS expected,
                        SUM(a.status = 'Present') AS present,
                        SUM(a.status = 'Late') AS late $from WHERE $w",
            $p,
        ) ?:
        [];
    $expected = (int) ($row['expected'] ?? 0);
    $present = (int) ($row['present'] ?? 0);
    $late = (int) ($row['late'] ?? 0);

    $recent = array_map(
        fn($x) => [
            'name' => $x['full_name'],
            'event' => $x['title'],
            'code' => $x['ticket_code'],
            'seats' => (int) $x['seats'],
            'time' => date('g:i A', strtotime($x['checked_in_at'])),
            'status' => $x['status'],
        ],
        db_all(
            "SELECT u.full_name, e.title, MIN(r.ticket_code) AS ticket_code, COUNT(*) AS seats, MAX(a.checked_in_at) AS checked_in_at, a.status $from
                WHERE $w AND a.id IS NOT NULL GROUP BY $bk, a.status, DATE_FORMAT(a.checked_in_at, '%Y-%m-%d %H:%i'), u.full_name, e.title
                ORDER BY checked_in_at DESC LIMIT 12",
            $p,
        ),
    );
    $waiting = array_map(
        fn($x) => ['seats' => (int) $x['seats']] + $x,
        db_all(
            "SELECT u.full_name AS name, e.title AS event, MIN(r.ticket_code) AS code, COUNT(*) AS seats, COALESCE(MIN(r.ticket_name),'') AS ticket $from
             WHERE $w AND r.status = 'Approved' AND a.id IS NULL GROUP BY $bk, u.full_name, e.title ORDER BY u.full_name LIMIT 300",
            $p,
        ),
    );
    return [
        'expected' => $expected,
        'present' => $present,
        'late' => $late,
        'in' => $present + $late,
        'left' => max(0, $expected - $present - $late),
        'recent' => $recent,
        'waiting' => $waiting,
    ];
}

/** Full web address of an event's public page (this is what the event QR code contains). */
function event_url(int $id): string {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $dir = APP_URL;
    $path = '/event.php?scan=1&id=' . $id;

    // Opened from another address (a Wi-Fi IP or a real domain)? A phone can use the same address.
    if (!preg_match('/^(localhost|127\.|\[?::1)/i', $host)) {
        return $scheme . '://' . $host . $dir . $path;
    }

    // Opened as "localhost": a phone cannot reach that, so try this computer's Wi-Fi address first,
    // then the MAIL_BASE_URL from config.php.
    $port = preg_match('/:(\d+)$/', $host, $m) ? ':' . $m[1] : '';
    $ip = @gethostbyname((string) gethostname());
    if ($ip && filter_var($ip, FILTER_VALIDATE_IP) && strpos($ip, '127.') !== 0) {
        return $scheme . '://' . $ip . $port . $dir . $path;
    }
    if (defined('MAIL_BASE_URL') && MAIL_BASE_URL !== '') {
        return rtrim(MAIL_BASE_URL, '/') . $path;
    }
    return $scheme . '://' . $host . $dir . $path;
}
