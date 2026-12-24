// Admin > Manage Events: create / edit form helpers.
// Show / hide the form with the "New event" button.
(function () {
    var b = document.getElementById('toggleForm'),
        w = document.getElementById('evFormWrap');
    if (!b || !w) return;
    b.addEventListener('click', function () {
        w.hidden = !w.hidden;
        if (!w.hidden) w.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
})();
// Friendly summary of the schedule.
(function () {
    var a = document.getElementById('evStart'),
        b = document.getElementById('evEnd'),
        n = document.getElementById('durNote');
    if (!a || !n) return;
    function f() {
        if (!a.value || !b.value) {
            n.textContent = '';
            return;
        }
        var d = Math.round((new Date(b.value) - new Date(a.value)) / 864e5) + 1;
        n.innerHTML =
            '<i class="bi bi-calendar-range me-1"></i>This event runs for <b>' +
            d +
            ' day' +
            (d > 1 ? 's' : '') +
            '</b>.';
    }
    a.addEventListener('change', f);
    b.addEventListener('change', f);
    setTimeout(f, 0);
})();
// End date can never be before the start date; picking a start date fills the end date for one-day events.
(function () {
    var a = document.getElementById('evStart'),
        b = document.getElementById('evEnd');
    if (!a || !b) return;
    function f() {
        b.min = a.value;
        if (!b.value || b.value < a.value) b.value = a.value;
    }
    a.addEventListener('change', f);
    f();
})();
// Block past start date / time using the current date and time
(function () {
    var d = document.getElementById('evStart'),
        t = document.getElementById('evStartTime');
    if (!d || !t) return;
    var form = d.form;
    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }
    function today() {
        var n = new Date();
        return n.getFullYear() + '-' + pad(n.getMonth() + 1) + '-' + pad(n.getDate());
    }
    function nowT() {
        var n = new Date();
        return pad(n.getHours()) + ':' + pad(n.getMinutes());
    }
    function check() {
        d.min = today();
        var bad = '';
        if (d.value && d.value < today()) bad = 'The start date has already passed. Choose today or a future date.';
        else if (d.value === today() && t.value && t.value < nowT())
            bad = 'The start time has already passed (it is now ' + nowT() + '). Choose a later time.';
        t.min = d.value === today() ? nowT() : '';
        t.setCustomValidity(bad && d.value === today() ? bad : '');
        d.setCustomValidity(bad && d.value < today() ? bad : '');
    }
    d.addEventListener('change', check);
    t.addEventListener('input', check);
    t.addEventListener('change', check);
    form.addEventListener('submit', check, true);
    check();
})();
// Add a new category as a ticked check box (also works if the admin only types it and saves).
(function () {
    var box = document.getElementById('catBox'),
        inp = document.getElementById('newCat'),
        btn = document.getElementById('addCat');
    if (!box) return;
    function add() {
        var parts = inp.value.split(',');
        parts.forEach(function (raw) {
            var v = raw.replace(/\s+/g, ' ').trim().slice(0, 40);
            if (!v) return;
            var dup = false;
            box.querySelectorAll('input').forEach(function (i) {
                if (i.value.toLowerCase() === v.toLowerCase()) {
                    i.checked = true;
                    dup = true;
                }
            });
            if (dup) return;
            var l = document.createElement('label');
            l.className = 'cat-opt';
            var c = document.createElement('input');
            c.type = 'checkbox';
            c.name = 'cats[]';
            c.value = v;
            c.checked = true;
            var sp = document.createElement('span');
            sp.textContent = v;
            l.appendChild(c);
            l.appendChild(sp);
            box.appendChild(l);
        });
        inp.value = '';
    }
    btn.addEventListener('click', add);
    inp.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            add();
        }
    });
})();
