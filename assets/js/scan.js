// Event pop-up opened by scanning the event QR code.
// Cancel / X: close this tab if the browser allows it (opened by a scan), otherwise go to the events list.
['scanClose', 'scanCancel'].forEach(function (id) {
    document.getElementById(id).addEventListener('click', function (event) {
        event.preventDefault();
        var href = this.href;
        window.close();
        setTimeout(function () {
            location.href = href;
        }, 150);
    });
});
