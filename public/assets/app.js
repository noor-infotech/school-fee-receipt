// school-fee-receipt client helpers: fee lines, total preview, UPI QR.
// QR library: kazuhikoarase/qrcode-generator (MIT), vendored in assets/vendor/.
(function () {
  'use strict';

  function parseAmount(value) {
    var n = parseFloat(String(value || '').trim());
    return isNaN(n) || n < 0 ? 0 : n;
  }

  function updateTotal() {
    var preview = document.getElementById('total-preview');
    if (!preview) return;
    var total = 0;
    document.querySelectorAll('.line-amount').forEach(function (input) {
      total += parseAmount(input.value);
    });
    var discount = document.getElementById('discount');
    if (discount) total -= parseAmount(discount.value);
    preview.textContent = '₹' + total.toFixed(2);
  }

  function bindLine(row) {
    row.querySelectorAll('input').forEach(function (input) {
      input.addEventListener('input', updateTotal);
    });
    var remove = row.querySelector('.remove-line');
    if (remove) {
      remove.addEventListener('click', function () {
        var container = document.getElementById('fee-lines');
        if (container && container.children.length > 1) {
          row.remove();
        } else {
          row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
        }
        updateTotal();
      });
    }
  }

  function addLine(label, amount) {
    var container = document.getElementById('fee-lines');
    if (!container) return;
    var first = container.querySelector('.fee-line');
    // Reuse the first empty row instead of piling up blank rows.
    if (first) {
      var inputs = first.querySelectorAll('input');
      if (inputs[0].value === '' && inputs[1].value === '') {
        inputs[0].value = label || '';
        inputs[1].value = amount || '';
        updateTotal();
        return;
      }
    }
    var row = document.createElement('div');
    row.className = 'fee-line';
    row.innerHTML =
      '<input name="line_label[]" placeholder="Fee head (e.g. Tuition Fee)" list="fee-head-list">' +
      '<input name="line_amount[]" placeholder="Amount ₹" inputmode="decimal" class="line-amount">' +
      '<button type="button" class="btn small remove-line">Remove</button>';
    var inputs2 = row.querySelectorAll('input');
    inputs2[0].value = label || '';
    inputs2[1].value = amount || '';
    container.appendChild(row);
    bindLine(row);
    updateTotal();
  }

  document.querySelectorAll('.fee-line').forEach(bindLine);
  var addButton = document.getElementById('add-line');
  if (addButton) addButton.addEventListener('click', function () { addLine('', ''); });
  document.querySelectorAll('.quick-add').forEach(function (button) {
    button.addEventListener('click', function () {
      addLine(button.getAttribute('data-label'), button.getAttribute('data-amount'));
    });
  });
  var discount = document.getElementById('discount');
  if (discount) discount.addEventListener('input', updateTotal);
  updateTotal();

  // Render UPI QR codes client-side. Payload is generated server-side;
  // this only draws it. It does not confirm any payment.
  document.querySelectorAll('.qr-code[data-upi-payload]').forEach(function (el) {
    var payload = el.getAttribute('data-upi-payload');
    if (!payload || typeof window.qrcode !== 'function') return;
    try {
      window.qrcode.stringToBytes = window.qrcode.stringToBytesFuncs['UTF-8'];
      var qr = window.qrcode(0, 'M');
      qr.addData(payload, 'Byte');
      qr.make();
      var count = qr.getModuleCount();
      var html = '<table aria-hidden="true">';
      for (var r = 0; r < count; r++) {
        html += '<tr>';
        for (var c = 0; c < count; c++) {
          html += '<td class="' + (qr.isDark(r, c) ? 'dark' : '') + '"></td>';
        }
        html += '</tr>';
      }
      html += '</table>';
      el.innerHTML = html;
    } catch (err) {
      el.textContent = payload;
    }
  });
})();
