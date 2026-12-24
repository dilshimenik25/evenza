// Live search + category chips on events.php
(function () {
    var q = document.getElementById('q'),
        items = document.querySelectorAll('.ev-item'),
        none = document.getElementById('none'),
        cat = '';
    function apply() {
        var t = q.value.trim().toLowerCase(),
            shown = 0;
        items.forEach(function (el) {
            var ok =
                (!cat || el.dataset.cat.indexOf('|' + cat + '|') !== -1) && (!t || el.dataset.text.indexOf(t) !== -1);
            el.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        none.style.display = shown ? 'none' : 'block';
    }
    q.addEventListener('input', apply);
    document.getElementById('chips').addEventListener('click', function (e) {
        var b = e.target.closest('.chip');
        if (!b) return;
        document.querySelectorAll('.chip').forEach(function (c) {
            c.classList.remove('active');
        });
        b.classList.add('active');
        cat = b.dataset.cat;
        apply();
    });
})();

// QR code on every event card: scan it with a phone to open the event page.
(function () {
    if (!window.QRCode) return;
    document.querySelectorAll('.ev-qr-box').forEach(function (b) {
        new QRCode(b, {
            text: b.dataset.url,
            width: 220,
            height: 220,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M,
        });
    });
})();
