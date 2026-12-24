// Admin > Event reports: page behaviour.
// Search inside one event's participant list
document.querySelectorAll('[data-rp-filter]').forEach(function (inp) {
    inp.addEventListener('input', function () {
        var box = inp.closest('.rp-body'),
            q = inp.value.trim().toLowerCase(),
            n = 0;
        box.querySelectorAll('[data-rp-row]').forEach(function (r) {
            var ok = !q || r.textContent.toLowerCase().indexOf(q) !== -1;
            r.hidden = !ok;
            if (ok) n++;
        });
        box.querySelector('[data-rp-count]').textContent = n;
        if (window.evFitLists) window.evFitLists();
    });
});
