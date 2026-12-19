// Shows the payment date only when the status is "Pago" (unless the installment is locked).
(function () {
  'use strict';

  var status = document.getElementById('f-status');
  var field = document.getElementById('pay-date-field');
  var input = document.getElementById('f-pay_date');
  if (!status || !field || !input) return;
  // A locked installment (previous ones unpaid) keeps every field disabled.
  if (status.form && status.form.hasAttribute('data-locked')) return;

  function sync() {
    var paid = status.value === 'paid';
    field.hidden = !paid;
    input.disabled = !paid;
  }

  status.addEventListener('change', sync);
  sync();
})();

// Previews the plan while the amount is typed: the balance owed is split evenly among the unpaid installments
// that follow, the leftover cents going to the last one. Mirrors OrderInstallmentService::changeAmount.
(function () {
  'use strict';

  var amount = document.getElementById('f-amount');
  var table = document.getElementById('installment-plan');
  if (!amount || !table || amount.disabled) return;

  var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr')).map(function (tr) {
    var cell = tr.querySelector('[data-cents]');
    return {
      cell: cell,
      cents: parseInt(cell.getAttribute('data-cents'), 10),
      number: parseInt(tr.getAttribute('data-number'), 10),
      paid: tr.hasAttribute('data-paid'),
      current: tr.hasAttribute('data-current'),
      text: cell.textContent
    };
  });

  // Accepts "1234.56", "1234,56" and "1.234,56", like Money::parse. Returns null when invalid.
  function parse(raw) {
    var s = raw.trim();
    if (s.indexOf(',') !== -1) s = s.replace(/\./g, '').replace(',', '.');
    if (!/^\d*\.?\d{0,2}$/.test(s) || s === '' || s === '.') return null;
    var parts = s.split('.');
    return parseInt(parts[0] || '0', 10) * 100 + parseInt(((parts[1] || '') + '00').slice(0, 2), 10);
  }

  function format(cents) {
    var reais = String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return 'R$ ' + reais + ',' + ('0' + (cents % 100)).slice(-2);
  }

  function restore() {
    rows.forEach(function (r) {
      r.cell.textContent = r.text;
      r.cell.classList.remove('changed');
    });
  }

  function preview() {
    var typed = parse(amount.value);
    var current = rows.filter(function (r) { return r.current; })[0];
    var following = rows.filter(function (r) { return !r.paid && r.number > current.number; });
    if (typed === null || typed <= 0 || typed === current.cents) return restore();

    var total = 0;
    var paidElsewhere = 0;
    rows.forEach(function (r) {
      total += r.cents;
      if (!r.current && r.paid) paidElsewhere += r.cents;
    });
    var owed = total - paidElsewhere - typed;
    if (following.length > 0 && owed < following.length) return restore();

    restore();
    current.cell.textContent = format(typed);
    current.cell.classList.add('changed');
    if (following.length === 0) return;
    var base = Math.floor(owed / following.length);
    var leftover = owed - base * following.length;
    following.forEach(function (r, index) {
      r.cell.textContent = format(index === following.length - 1 ? base + leftover : base);
      r.cell.classList.add('changed');
    });
  }

  amount.addEventListener('input', preview);
  preview();
})();
