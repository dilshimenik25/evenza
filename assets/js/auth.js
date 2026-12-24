(function () {
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        var targetId = btn.getAttribute('data-toggle-password');
        var input = document.getElementById(targetId);
        if (!input) return;

        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.setAttribute('title', show ? 'Hide password' : 'Show password');

            var icon = btn.querySelector('i');
            if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });

    // Backward compatibility with the existing login toggle.
    var oldBtn = document.getElementById('pwToggle');
    if (oldBtn && !oldBtn.hasAttribute('data-toggle-password')) {
        oldBtn.setAttribute('data-toggle-password', 'password');

        var input = document.getElementById('password');
        if (input)
            oldBtn.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                oldBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                oldBtn.setAttribute('title', show ? 'Hide password' : 'Show password');

                var icon = oldBtn.querySelector('i');
                if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            });
    }

    // Confirm password toggle.
    var confirmBtn = document.getElementById('pwToggle2');
    if (confirmBtn && !confirmBtn.hasAttribute('data-toggle-password')) {
        confirmBtn.setAttribute('data-toggle-password', 'confirm');

        var confirmInput = document.getElementById('confirm');
        if (confirmInput)
            confirmBtn.addEventListener('click', function () {
                var show = confirmInput.type === 'password';
                confirmInput.type = show ? 'text' : 'password';
                confirmBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                confirmBtn.setAttribute('title', show ? 'Hide password' : 'Show password');

                var icon = confirmBtn.querySelector('i');
                if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            });
    }
})();

// Phone fields: only digits, at most 10.
document.querySelectorAll('[data-phone]').forEach(function (i) {
    i.addEventListener('input', function () {
        i.value = i.value.replace(/\D/g, '').slice(0, 10);
    });
});
