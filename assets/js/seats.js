// Booking card on the event page: seat stepper, live total, school-student option.
(function () {
  var f = document.getElementById('bookForm');
  if (!f) return;
  var max = parseInt(f.dataset.max, 10) || 1;
  var qty = f.querySelector('[name=quantity]');
  var total = document.getElementById('bookTotal');
  var btnText = document.getElementById('bookBtnText');
  var box = document.getElementById('schoolBox');
  var file = document.getElementById('letterFile');
  var seatRow = document.getElementById('seatRow');
  var schoolOpt = document.getElementById('schoolOpt');
  var startText = btnText ? btnText.textContent : '';

  function price() {
    var r = f.querySelector('[name=ticket_id]:checked') || f.querySelector('[name=ticket_id]');
    return r ? parseFloat(r.getAttribute('data-price') || '0') : 0;
  }
  function fmt(n) {
    return n <= 0 ? 'Free' : 'LKR ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function isSchool() {
    var r = f.querySelector('[name=pay_method]:checked');
    return !!r && r.value === 'school';
  }
  function render() {
    var p = price();
    if (schoolOpt) {                       // school option only makes sense for a paid ticket
      schoolOpt.style.display = p > 0 ? '' : 'none';
      if (p <= 0) { var pay = f.querySelector('[name=pay_method][value=pay]'); if (pay) pay.checked = true; }
    }
    var school = isSchool();
    if (school) qty.value = 1;
    if (box) box.hidden = !school;
    if (file) file.required = school;
    if (seatRow) seatRow.style.opacity = school ? '.45' : '1';
    f.querySelectorAll('.stepper button').forEach(function (b) { b.disabled = school; });
    var n = parseInt(qty.value, 10) || 1;
    total.textContent = school ? 'Free after approval' : fmt(p * n);
    if (btnText) btnText.textContent = school ? 'Send request' : startText;
  }
  f.querySelectorAll('.stepper button').forEach(function (b) {
    b.addEventListener('click', function () {
      var n = (parseInt(qty.value, 10) || 1) + parseInt(b.dataset.step, 10);
      qty.value = Math.max(1, Math.min(max, n));
      render();
    });
  });
  f.addEventListener('change', render);
  render();
})();
