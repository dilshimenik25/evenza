// My Certificates: copy the verification link.
// "Copy verification link": anyone can open it to check the e-signature.
document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
        var u = new URL(b.dataset.copy, document.baseURI).href,
            ic = b.querySelector('i');
        function done() {
            ic.className = 'bi bi-check2';
            setTimeout(function () {
                ic.className = 'bi bi-link-45deg';
            }, 1600);
        }
        if (navigator.clipboard) {
            navigator.clipboard.writeText(u).then(done, function () {
                prompt('Copy this link', u);
            });
        } else {
            prompt('Copy this link', u);
        }
    });
});
