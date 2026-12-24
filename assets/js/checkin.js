// QR check-in screen: camera scanning (jsQR), manual entry, live lists.
(function () {
    var C = window.CHECKIN;
    var $ = function (id) {
        return document.getElementById(id);
    };
    var input = $('codeInput'),
        form = $('codeForm');
    var busy = false,
        lastCode = '',
        lastAt = 0,
        feed = C.feed;

    /* ---------- rendering (textContent only, so names can never inject HTML) ---------- */
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }
    function initials(n) {
        var p = n.trim().split(/\s+/);
        return ((p[0] || '').charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toUpperCase();
    }

    function drawStats() {
        $('stExpected').textContent = feed.expected;
        $('stIn').textContent = feed.in;
        $('stLate').textContent = feed.late;
        $('stLeft').textContent = feed.left;
        $('stBar').style.width = (feed.expected ? Math.round((feed.in / feed.expected) * 100) : 0) + '%';
    }
    function drawRecent() {
        var box = $('recentList');
        box.textContent = '';
        if (!feed.recent.length) {
            box.appendChild(el('div', 'sub py-3 text-center', 'No check-ins yet.'));
            return;
        }
        feed.recent.forEach(function (r) {
            var row = el('div', 'row-item');
            row.appendChild(el('div', 'mini-avatar', initials(r.name)));
            var mid = el('div', 'flex-grow-1');
            mid.appendChild(el('div', 'fw-semibold', r.name + (r.seats > 1 ? ' · ' + r.seats + ' seats' : '')));
            mid.appendChild(el('div', 'sub', r.event));
            row.appendChild(mid);
            row.appendChild(el('span', 'sub', r.time));
            row.appendChild(el('span', 'pill ' + r.status, r.status));
            box.appendChild(row);
        });
    }
    function drawWaiting() {
        var box = $('waitList'),
            q = $('waitSearch').value.trim().toLowerCase();
        box.textContent = '';
        var list = feed.waiting.filter(function (w) {
            return !q || (w.name + ' ' + w.code + ' ' + w.event).toLowerCase().indexOf(q) !== -1;
        });
        $('waitCount').textContent = '(' + feed.waiting.length + ')';
        if (!list.length) {
            box.appendChild(
                el('div', 'sub py-3 text-center', feed.waiting.length ? 'No match.' : 'Everyone expected has arrived.'),
            );
            return;
        }
        list.forEach(function (w) {
            var row = el('div', 'row-item');
            row.appendChild(el('div', 'mini-avatar', initials(w.name)));
            var mid = el('div', 'flex-grow-1');
            mid.appendChild(el('div', 'fw-semibold', w.name + (w.seats > 1 ? ' · ' + w.seats + ' seats' : '')));
            mid.appendChild(el('div', 'sub', w.event + (w.ticket ? ' · ' + w.ticket : '') + ' · ' + w.code));
            row.appendChild(mid);
            var num = null;
            if (w.seats > 1) {
                num = el('input', 'form-control form-control-sm');
                num.type = 'number';
                num.min = 1;
                num.max = w.seats;
                num.value = w.seats;
                num.style.width = '64px';
                num.title = 'How many seats are arriving now';
                row.appendChild(num);
            }
            var b = el('button', 'btn-mini', 'Check in');
            b.type = 'button';
            b.addEventListener('click', function () {
                send(w.code, num ? num.value : '');
            });
            row.appendChild(b);
            box.appendChild(row);
        });
    }
    function drawAll() {
        drawStats();
        drawRecent();
        drawWaiting();
    }

    var hideTimer;
    function showResult(res) {
        var box = $('ciResult'),
            icons = {
                success: 'bi-check-circle-fill',
                warning: 'bi-exclamation-triangle-fill',
                info: 'bi-info-circle-fill',
                danger: 'bi-x-octagon-fill',
            };
        box.hidden = false;
        box.className = 'ci-result ' + res.level;
        $('ciIcon').className = 'bi ' + (icons[res.level] || icons.info);
        $('ciTitle').textContent = res.who || (res.level === 'danger' ? 'Not accepted' : '');
        var sub =
            res.msg + (res.event && res.ok ? ' · ' + res.event : '') + (res.ticket && res.ok ? ' · ' + res.ticket : '');
        $('ciSub').textContent = sub;
        clearTimeout(hideTimer);
        hideTimer = setTimeout(function () {
            box.hidden = true;
        }, 8000);
        try {
            if (navigator.vibrate) navigator.vibrate(res.ok ? 60 : [80, 60, 80]);
        } catch (e) {}
    }

    /* ---------- talking to admin/checkin.php ---------- */
    function send(code, seats) {
        if (busy) return;
        busy = true;
        var body = new URLSearchParams({
            csrf: C.csrf,
            code: code,
            event_id: C.event,
            action: 'checkin',
            seats: seats || '',
        });
        fetch('admin/checkin.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'fetch' },
            body: body,
            credentials: 'same-origin',
        })
            .then(function (r) {
                return r.json();
            })
            .then(function (res) {
                if (res.feed) {
                    feed = res.feed;
                    drawAll();
                }
                showResult(res);
            })
            .catch(function () {
                showResult({
                    ok: false,
                    level: 'danger',
                    msg: 'Could not reach the server. Your session may have expired: reload the page.',
                });
            })
            .then(function () {
                busy = false;
                input.value = '';
                input.focus();
            });
    }
    function refresh() {
        if (busy || document.hidden) return;
        fetch('admin/checkin.php?feed=1&event=' + C.event, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) {
                return r.json();
            })
            .then(function (f) {
                feed = f;
                drawAll();
            })
            .catch(function () {});
    }

    var seatsInput = $('seatsInput');
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (input.value.trim()) send(input.value, seatsInput ? seatsInput.value : '');
        if (seatsInput) seatsInput.value = '';
    });
    $('waitSearch').addEventListener('input', drawWaiting);
    setInterval(refresh, 10000); // other doors / other staff show up here too
    drawAll();

    /* ---------- camera scanning ---------- */
    var video = $('camVideo'),
        canvas = $('camCanvas'),
        ctx = canvas.getContext('2d', { willReadFrequently: true });
    var stream = null,
        raf = 0,
        facing = 'environment';

    function stopCam() {
        cancelAnimationFrame(raf);
        raf = 0;
        if (stream) {
            stream.getTracks().forEach(function (t) {
                t.stop();
            });
            stream = null;
        }
        video.srcObject = null;
        $('camWrap').hidden = true;
        $('camSwitch').hidden = true;
        $('camBtn').innerHTML = '<i class="bi bi-camera-video me-1"></i>Start camera';
    }
    var detector = null;
    try {
        if ('BarcodeDetector' in window) detector = new BarcodeDetector({ formats: ['qr_code'] });
    } catch (e) {
        detector = null;
    }
    var scanning = false,
        frames = 0;

    function gotCode(text) {
        var now = Date.now();
        // ignore the same QR for 4 seconds so one ticket is not submitted again and again
        if (text !== lastCode || now - lastAt > 4000) {
            lastCode = text;
            lastAt = now;
            $('camHint').textContent = 'QR read: ' + text;
            send(text);
        }
    }
    function tick() {
        if (!stream) return;
        raf = requestAnimationFrame(tick);
        if (busy || scanning || video.readyState < 2 || !video.videoWidth) return;
        frames++;
        if (frames % 2) return; // look at every 2nd frame: lighter on slow PCs
        scanning = true;
        if (detector) {
            // built-in browser scanner (Chrome / Edge / Android): fast and accurate
            detector
                .detect(video)
                .then(function (codes) {
                    if (codes.length) gotCode(codes[0].rawValue);
                })
                .catch(function () {})
                .then(function () {
                    scanning = false;
                });
            return;
        }
        if (!window.jsQR) {
            scanning = false;
            $('camHint').innerHTML =
                '<span class="text-danger">The QR reader script did not load (no internet?).</span> Type the code in the box instead.';
            return;
        }
        var scale = Math.min(1, 720 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var qr = jsQR(img.data, img.width, img.height, { inversionAttempts: 'attemptBoth' });
        if (qr && qr.data) gotCode(qr.data);
        scanning = false;
    }
    function startCam() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            $('camHint').innerHTML =
                '<span class="text-danger">This browser blocks the camera on this address.</span> Open the page on <b>http://localhost/…</b> or over <b>https</b>, or type / scan the code in the box below.';
            return;
        }
        navigator.mediaDevices
            .getUserMedia({ video: { facingMode: { ideal: facing } }, audio: false })
            .then(function (s) {
                stream = s;
                video.srcObject = s;
                video.play();
                $('camWrap').hidden = false;
                $('camSwitch').hidden = false;
                $('camBtn').innerHTML = '<i class="bi bi-camera-video-off me-1"></i>Stop camera';
                frames = 0;
                scanning = false;
                $('camHint').textContent =
                    'Camera on. Hold the QR flat, 15–30 cm away, screen brightness high, fill the white frame.';
                raf = requestAnimationFrame(tick);
            })
            .catch(function () {
                $('camHint').innerHTML =
                    '<span class="text-danger">Camera permission was denied or no camera was found.</span> You can still type or scan the code in the box below.';
            });
    }
    $('camBtn').addEventListener('click', function () {
        stream ? stopCam() : startCam();
    });
    $('camSwitch').addEventListener('click', function () {
        facing = facing === 'environment' ? 'user' : 'environment';
        stopCam();
        startCam();
    });
    document.addEventListener('visibilitychange', function () {
        if (document.hidden && stream) stopCam();
    });
})();
