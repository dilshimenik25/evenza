// My QR Codes: draws the QR code of each booking.
document.querySelectorAll('.tk-qr').forEach(function (box) {
    new QRCode(box, { text: box.dataset.code, width: 380, height: 380, correctLevel: QRCode.CorrectLevel.M });
});
