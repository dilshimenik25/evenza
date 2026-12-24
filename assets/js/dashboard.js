// Top-bar filter: hides list rows that don't match what was typed.
(function () {
    var box = document.getElementById('pageSearch');
    if (!box) return;
    box.addEventListener('input', function () {
        var t = box.value.trim().toLowerCase();
        document.querySelectorAll('.searchable').forEach(function (row) {
            row.style.display = !t || row.textContent.toLowerCase().indexOf(t) !== -1 ? '' : 'none';
        });
    });
})();
