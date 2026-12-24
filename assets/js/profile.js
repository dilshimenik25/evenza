// My Profile: tabs, photo preview, phone counter and password strength.
(function () {
    // ---- tabs (the address #security opens the password tab) ----
    var tabs = document.querySelectorAll('.prof-tabs button');
    function show(n) {
        tabs.forEach(function (b) {
            b.classList.toggle('on', b.dataset.tab === n);
        });
        document.getElementById('pane-details').hidden = n !== 'details';
        document.getElementById('pane-security').hidden = n !== 'security';
        if (history.replaceState) history.replaceState(null, '', '#' + n);
    }
    tabs.forEach(function (b) {
        b.addEventListener('click', function () {
            show(b.dataset.tab);
        });
    });
    if (location.hash === '#security') show('security');

    // ---- live photo preview ----
    var pic = document.getElementById('picInput'),
        img = document.getElementById('avImg'),
        txt = document.getElementById('avTxt');
    pic.addEventListener('change', function () {
        var f = pic.files[0];
        if (!f) return;
        if (f.size > 2 * 1024 * 1024) {
            alert('Please choose an image up to 2 MB.');
            pic.value = '';
            return;
        }
        var r = new FileReader();
        r.onload = function (e) {
            img.src = e.target.result;
            img.hidden = false;
            if (txt) txt.hidden = true;
            dirty();
        };
        r.readAsDataURL(f);
    });
    document.querySelector('.prof-avatar').addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            pic.click();
        }
    });

    // ---- the Save button only lights up when something changed ----
    var name = document.getElementById('pfName'),
        phone = document.getElementById('pfPhone'),
        save = document.getElementById('saveBtn'),
        note = document.getElementById('dirtyNote'),
        undo = document.getElementById('resetBtn'),
        cnt = document.getElementById('phoneCount'),
        orig = { n: name.value, p: phone.value },
        origSrc = img.getAttribute('src');
    function counter() {
        var l = phone.value.replace(/\D/g, '').length;
        cnt.textContent = l + ' / 10 digits';
        cnt.classList.toggle('ok', l === 10);
    }
    function dirty() {
        var ch = name.value !== orig.n || phone.value !== orig.p || pic.files.length > 0;
        save.disabled = !ch;
        undo.hidden = !ch;
        note.textContent = ch ? 'You have unsaved changes.' : 'No changes yet.';
        document.getElementById('heroName').textContent = name.value || orig.n;
        counter();
    }
    [name, phone].forEach(function (i) {
        i.addEventListener('input', dirty);
    });
    undo.addEventListener('click', function () {
        name.value = orig.n;
        phone.value = orig.p;
        pic.value = '';
        if (origSrc) {
            img.src = origSrc;
        } else {
            img.hidden = true;
            if (txt) txt.hidden = false;
        }
        dirty();
    });
    document.getElementById('profForm').addEventListener('submit', function (e) {
        if (phone.value.replace(/\D/g, '').length !== 10) {
            e.preventDefault();
            phone.focus();
            cnt.textContent = 'Phone number must be exactly 10 digits.';
            cnt.classList.remove('ok');
        }
    });
    counter();

    // ---- password: show/hide, strength, match ----
    document.querySelectorAll('[data-eye]').forEach(function (b) {
        b.addEventListener('click', function () {
            var i = document.getElementById(b.dataset.eye);
            var show = i.type === 'password';
            i.type = show ? 'text' : 'password';
            b.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });
    var pn = document.getElementById('pwNew'),
        pc = document.getElementById('pwCon'),
        bar = document.getElementById('pwBar'),
        pt = document.getElementById('pwTxt'),
        pm = document.getElementById('pwMatch');
    function strength() {
        var v = pn.value,
            sc = 0;
        if (v.length >= 8) sc++;
        if (/[A-Z]/.test(v) && /[a-z]/.test(v)) sc++;
        if (/\d/.test(v)) sc++;
        if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) sc++;
        var cols = ['#e7e5e4', '#ef4444', '#f59e0b', '#84cc16', '#16a34a'],
            lab = ['At least 8 characters.', 'Weak', 'Fair', 'Good', 'Strong'];
        bar.style.width = (v ? sc * 25 : 0) + '%';
        bar.style.background = cols[v ? sc : 0];
        pt.textContent = v ? lab[sc] : lab[0];
        match();
    }
    function match() {
        if (!pc.value) {
            pm.textContent = '';
            return;
        }
        var ok = pc.value === pn.value;
        pm.textContent = ok ? 'Passwords match.' : 'Passwords do not match yet.';
        pm.style.color = ok ? '#16a34a' : '#b91c1c';
    }
    pn.addEventListener('input', strength);
    pc.addEventListener('input', match);
})();
