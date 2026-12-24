// Admin > Participants: search inside one event's participant list.
// 10-digit counter under phone fields, and show/hide password buttons
document.querySelectorAll('[data-phone]').forEach(function (i) {
    var c = i.parentNode.querySelector('[data-count]');
    if (!c) return;
    function u() {
        var l = i.value.replace(/\D/g, '').length;
        c.textContent = l + ' / 10 digits';
        c.classList.toggle('ok', l === 10);
    }
    i.addEventListener('input', u);
    u();
});
document.querySelectorAll('[data-eye]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.eye),
            sh = i.type === 'password';
        i.type = sh ? 'text' : 'password';
        b.querySelector('i').className = sh ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
});
