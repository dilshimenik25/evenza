// Draws the QR code for a ticket when the "Show QR" modal opens.
(function () {
  var modal = document.getElementById('qrModal');
  if (!modal) return;
  modal.addEventListener('show.bs.modal', function (ev) {
    var b = ev.relatedTarget, box = document.getElementById('qrBox');
    box.innerHTML = '';
    document.getElementById('qrTitle').textContent = b.dataset.title;
    document.getElementById('qrCode').textContent = b.dataset.code;
    new QRCode(box, { text: b.dataset.code, width: 180, height: 180 });
  });
})();
