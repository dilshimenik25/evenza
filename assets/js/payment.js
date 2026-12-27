// Demo payment form: input formatting and live card preview.
// tidy typing only (spaces in the card number, slash in the expiry); nothing is sent anywhere else
document.getElementById('f_b').addEventListener('input', function () {
    this.value = this.value
        .replace(/\D/g, '')
        .slice(0, 19)
        .replace(/(.{4})/g, '$1 ')
        .trim();
});
document.getElementById('f_c').addEventListener('input', function () {
    var v = this.value.replace(/\D/g, '').slice(0, 4);
    this.value = v.length > 2 ? v.slice(0, 2) + '/' + v.slice(2) : v;
});
// live preview on the card picture (nothing leaves this page)
function pv(id, src, fallback, fmt) {
    var el = document.getElementById(id),
        i = document.getElementById(src);
    i.addEventListener('input', function () {
        el.textContent = fmt ? fmt(i.value) || fallback : i.value || fallback;
    });
}
pv('pvNum', 'f_b', '•••• •••• •••• ••••', function (v) {
    var d = v.replace(/\D/g, '');
    return (d + '•'.repeat(16))
        .slice(0, 16)
        .replace(/(.{4})/g, '$1 ')
        .trim();
});
pv('pvName', 'f_a', 'YOUR NAME', function (v) {
    return v.toUpperCase();
});
pv('pvExp', 'f_c', 'MM/YY');
