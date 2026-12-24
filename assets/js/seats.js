// Booking card on the event page: seat stepper, live total, school-student option.
(function () {
    var f = document.getElementById('bookForm');
    if (!f) return;
    var maxPay = parseInt(f.dataset.max, 10) || 1;
    var maxSchool = parseInt(f.dataset.schoolMax, 10) || 1;
    var seatMax = document.getElementById('seatMax');
    function curMax() {
        return isSchool() ? maxSchool : maxPay;
    }
    var qty = f.querySelector('[name=quantity]');
    var total = document.getElementById('bookTotal');
    var btnText = document.getElementById('bookBtnText');
    var box = document.getElementById('schoolBox');
    var file = document.getElementById('letterFile');
    var seatRow = document.getElementById('seatRow');
    var schoolOpt = document.getElementById('schoolOpt');
    var startText = btnText ? btnText.textContent : '';
    var namesBox = document.getElementById('seatNames');
    var holder = f.dataset.holder || 'you';

    // One name box per extra seat (seat 1 is the account holder), so each person gets their own name on the certificate.
    var lastN = 0;
    function renderNames(n) {
        if (!namesBox || n === lastN) return;
        lastN = n;
        var old = [];
        namesBox.querySelectorAll('input').forEach(function (i) {
            old.push(i.value);
        });
        namesBox.innerHTML = '';
        if (n < 2) {
            namesBox.hidden = true;
            return;
        }
        namesBox.hidden = false;
        var t = document.createElement('div');
        t.className = 'book-lbl';
        t.textContent = 'Who is each seat for?';
        namesBox.appendChild(t);
        var s1 = document.createElement('div');
        s1.className = 'sub';
        s1.textContent = 'Seat 1: ' + holder + ' (your account)';
        namesBox.appendChild(s1);
        for (var i = 2; i <= n; i++) {
            var inp = document.createElement('input');
            inp.type = 'text';
            inp.name = 'seat_names[]';
            inp.className = 'form-control';
            inp.maxLength = 100;
            inp.required = true;
            inp.placeholder = 'Seat ' + i + ': full name';
            inp.setAttribute('aria-label', 'Full name for seat ' + i);
            inp.autocomplete = 'off';
            inp.value = old[i - 2] || '';
            namesBox.appendChild(inp);
        }
    }

    function price() {
        var r = f.querySelector('[name=ticket_id]:checked') || f.querySelector('[name=ticket_id]');
        return r ? parseFloat(r.getAttribute('data-price') || '0') : 0;
    }
    function fmt(n) {
        return n <= 0
            ? 'Free'
            : 'LKR ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function isSchool() {
        var r = f.querySelector('[name=pay_method]:checked');
        return !!r && r.value === 'school';
    }
    function render() {
        var p = price();
        if (schoolOpt) {
            // school option only makes sense for a paid ticket
            schoolOpt.style.display = p > 0 ? '' : 'none';
            if (p <= 0) {
                var pay = f.querySelector('[name=pay_method][value=pay]');
                if (pay) pay.checked = true;
            }
        }
        var school = isSchool();
        var m = curMax();
        if (seatMax) seatMax.textContent = m;
        if ((parseInt(qty.value, 10) || 1) > m) qty.value = m; // keep the number inside the allowed range
        if (box) box.hidden = !school;
        if (file) file.required = school;
        var n = parseInt(qty.value, 10) || 1;
        renderNames(n);
        total.textContent = school ? 'Free after approval · ' + n + ' seat' + (n === 1 ? '' : 's') : fmt(p * n);
        if (btnText)
            btnText.textContent = school ? 'Send request for ' + n + ' seat' + (n === 1 ? '' : 's') : startText;
    }
    f.querySelectorAll('.stepper button').forEach(function (b) {
        b.addEventListener('click', function () {
            var n = (parseInt(qty.value, 10) || 1) + parseInt(b.dataset.step, 10);
            qty.value = Math.max(1, Math.min(curMax(), n));
            render();
        });
    });
    f.addEventListener('change', render);
    render();
})();
