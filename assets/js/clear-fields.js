// A cross on each filled field removes its value; "Clear form" empties everything.
(function () {
    document.querySelectorAll('#evFormWrap form, #eventModal form').forEach(addClearButtons);

    function addClearButtons(form) {
    var fields = form.querySelectorAll('input:not([type=hidden]):not([type=checkbox]), textarea');
    var crosses = [];
    function refresh() {
        crosses.forEach(function (c) {
            c.button.hidden = !c.field.value;
        });
    }
    function empty(field) {
        field.value = '';
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }
    fields.forEach(function (field) {
        var box = document.createElement('div');
        box.className = 'clear-wrap';
        field.parentNode.insertBefore(box, field);
        box.appendChild(field);
        var x = document.createElement('button');
        x.type = 'button';
        x.className = 'clear-x';
        x.innerHTML = '&times;';
        x.title = 'Clear this field';
        x.setAttribute('aria-label', 'Clear this field');
        x.addEventListener('click', function () {
            empty(field);
            refresh();
            field.focus();
        });
        box.appendChild(x);
        crosses.push({ field: field, button: x });
    });
    var save = form.querySelector('button[name=publish_now], button[type=submit]');
    if (save) {
        var all = document.createElement('button');
        all.type = 'button';
        all.className = 'btn btn-outline-danger';
        all.textContent = 'Clear form';
        all.addEventListener('click', function () {
            if (!confirm('Clear everything you entered in this form?')) return;
            form.querySelectorAll('input[type=checkbox]').forEach(function (c) {
                c.checked = false;
            });
            fields.forEach(empty);
            form.querySelectorAll('select').forEach(function (s) {
                s.selectedIndex = 0;
            });
            refresh();
        });
        save.parentNode.insertBefore(all, save);
    }
    ['input', 'change', 'click', 'keyup'].forEach(function (type) {
        form.addEventListener(type, refresh);
    });
    refresh();
    }
})();
