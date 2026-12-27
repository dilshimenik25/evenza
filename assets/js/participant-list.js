// Admin > Participants: search inside one event's participant list.
// phone fields take up to 10 digits, plus show/hide password buttons
document.querySelectorAll('[data-phone]').forEach(function (i) {
    i.addEventListener('input', function () {
        i.value = i.value.replace(/\D/g, '').slice(0, 10);
    });
});
document.querySelectorAll('[data-eye]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.eye),
            sh = i.type === 'password';
        i.type = sh ? 'text' : 'password';
        b.querySelector('i').className = sh ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
});
