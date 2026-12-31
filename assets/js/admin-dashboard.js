// Admin dashboard: create-event dates and search shortcut.
(function () {
    // Create-event window: the end date can never be before the start date.
    var start = document.getElementById('ev_date');
    var end = document.getElementById('ev_edate');
    if (start && end) {
        start.addEventListener('change', function () {
            end.min = start.value || start.min;
            if (!end.value || end.value < start.value) end.value = start.value;
        });
    }

    // Press "/" to jump to the search box.
    document.addEventListener('keydown', function (event) {
        var tag = event.target.tagName;
        if (event.key === '/' && tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') {
            event.preventDefault();
            document.getElementById('pageSearch').focus();
        }
    });
})();
