// Draws the event QR code and lets the admin download it.
(function () {
    var box = document.getElementById('qr');
    if (!box) return;

    var size = Number(box.dataset.size);
    new QRCode(box, {
        text: box.dataset.url,
        width: size,
        height: size,
        colorDark: '#000000',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M,
    });

    document.getElementById('qrDownload').addEventListener('click', function () {
        var link = document.createElement('a');
        link.href = box.querySelector('canvas').toDataURL('image/png');
        link.download = box.dataset.file;
        link.click();
    });
})();
