// Shows the payment date only when the status is "Pago".
(function () {
  'use strict';

  var status = document.getElementById('f-status');
  var field = document.getElementById('pay-date-field');
  var input = document.getElementById('f-pay_date');
  if (!status || !field || !input) return;

  function sync() {
    var paid = status.value === 'paid';
    field.hidden = !paid;
    input.disabled = !paid;
  }

  status.addEventListener('change', sync);
  sync();
})();
