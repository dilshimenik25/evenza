// Long tables: show the first 7 rows (newest first on most lists) and scroll for the rest,
// so the page does not grow taller and taller as records are added.
(function () {
    var VISIBLE = 7;
    var fit = function () {
        document.querySelectorAll('.table-responsive').forEach(function (box) {
            var table = box.querySelector('table');
            if (!table) return;
            box.classList.remove('scroll-list');
            box.style.maxHeight = '';
            var rows = Array.prototype.filter.call(table.querySelectorAll('tbody > tr'), function (r) {
                return !r.hidden;
            });
            if (rows.length <= VISIBLE || !table.offsetHeight) return; // short list, or inside a closed <details>
            var head = table.tHead ? table.tHead.offsetHeight : 0;
            var last = rows[VISIBLE - 1];
            var h = head + (last.offsetTop + last.offsetHeight) - rows[0].offsetTop;
            box.classList.add('scroll-list');
            box.style.maxHeight = h + 2 + 'px';
        });
    };
    // Card lists made of .row-item blocks (e.g. dashboard events): show data-rows items, scroll for the rest
    function fitRows() {
        document.querySelectorAll('.scroll-rows').forEach(function (box) {
            var n = parseInt(box.dataset.rows, 10) || 7,
                items = box.querySelectorAll('.row-item');
            box.style.maxHeight = '';
            box.classList.remove('is-scroll');
            if (items.length <= n || !box.offsetHeight) return;
            var last = items[n - 1];
            box.style.maxHeight = last.offsetTop + last.offsetHeight - items[0].offsetTop + 4 + 'px';
            box.classList.add('is-scroll');
        });
    }
    var tableFit = fit;
    fit = function () {
        tableFit();
        fitRows();
    };
    window.evFitLists = fit;
    window.addEventListener('load', fit);
    window.addEventListener('resize', fit);
    document.addEventListener('shown.bs.tab', fit); // dashboard Upcoming / Completed tabs
    document.addEventListener('toggle', fit, true); // <details> opened / closed
})();
