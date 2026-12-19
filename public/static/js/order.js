// Live preview of order totals. The server recalculates everything on save.
(function () {
  'use strict';

  var form = document.getElementById('order-form');
  if (!form) return;

  var rows = document.getElementById('item-rows');
  var template = document.getElementById('row-template');
  var togglePills = document.querySelectorAll('.toggle-pill');
  var paymentModeInput = document.getElementById('f-payment_mode');
  var singlePaymentDiv = document.getElementById('single-payment');
  var payment1SectionDiv = document.getElementById('payment-1-section');
  var payment2SectionDiv = document.getElementById('payment-2-section');
  var partialPaymentField = document.getElementById('partial-payment-field');

  // "1.234,56" | "1234,56" | "1234.56" -> cents (NaN when invalid)
  function parseCents(text) {
    text = String(text || '').trim();
    if (text === '') return 0;
    if (text.indexOf(',') !== -1) text = text.replace(/\./g, '').replace(',', '.');
    if (!/^\d*\.?\d{0,2}$/.test(text) || text === '.') return NaN;
    var parts = text.split('.');
    var frac = ((parts[1] || '') + '00').slice(0, 2);
    return parseInt(parts[0] || '0', 10) * 100 + parseInt(frac, 10);
  }

  function formatCents(cents) {
    var negative = cents < 0;
    cents = Math.abs(cents);
    var reais = String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    var rest = ('0' + (cents % 100)).slice(-2);
    return (negative ? '-' : '') + 'R$ ' + reais + ',' + rest;
  }

  function valid(n) { return typeof n === 'number' && !isNaN(n); }

  function updatePaymentMode(mode) {
    console.log('updatePaymentMode called with mode:', mode);
    paymentModeInput.value = mode;

    // Update toggle pills
    togglePills.forEach(function (pill) {
      pill.classList.toggle('active', pill.dataset.mode === mode);
    });

    // Show/hide payment sections
    console.log('Setting hidden attributes - singlePaymentDiv:', singlePaymentDiv?.id, 'hidden:', mode !== 'single');
    singlePaymentDiv.hidden = mode !== 'single';
    if (payment1SectionDiv) {
      console.log('payment1SectionDiv hidden:', mode !== 'combined');
      payment1SectionDiv.hidden = mode !== 'combined';
    }
    if (payment2SectionDiv) {
      console.log('payment2SectionDiv hidden:', mode !== 'combined');
      payment2SectionDiv.hidden = mode !== 'combined';
    }

    // Update required attribute
    var singleSelect = document.getElementById('f-payment_type_id');
    var payment1Select = document.getElementById('f-payment_type_id_1');
    var payment2Select = document.getElementById('f-payment_type_id_2');

    // Only the active mode's fields are submitted: the single and combined selects share a name.
    ['f-payment_type_id', 'f-installments', 'f-due_day'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.disabled = mode !== 'single';
    });
    ['f-payment_type_id_1', 'f-payment_type_id_2', 'f-partial_payment', 'f-installments-p2', 'f-due_day-p2'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.disabled = mode !== 'combined';
    });

    if (singleSelect) singleSelect.required = mode === 'single';
    if (payment1Select) payment1Select.required = mode === 'combined';
    if (payment2Select) payment2Select.required = mode === 'combined';

    // Update installment fields visibility for combined mode
    if (mode === 'combined') {
      filterPayment1Options();
      filterPayment2Options();
      updatePayment1Installments();
      updatePayment2Installments();
      updatePartialPaymentVisibility();
      updatePartialPayment2Visibility();
    }

    recalc();
  }

  function shouldShowPartialPayment() {
    var payment1Select = document.getElementById('f-payment_type_id_1');
    if (!payment1Select || !payment1Select.selectedOptions[0]) return false;

    var category = payment1Select.selectedOptions[0].getAttribute('data-category');
    // Show only for cash, creditcard, and debit (not credit)
    return category === 'cash' || category === 'credit_card' || category === 'debit';
  }

  function shouldShowPartialPayment2() {
    var payment2Select = document.getElementById('f-payment_type_id_2');
    if (!payment2Select || !payment2Select.selectedOptions[0]) return false;

    var category = payment2Select.selectedOptions[0].getAttribute('data-category');
    // Show only for cash, creditcard, and debit (not credit)
    return category === 'cash' || category === 'credit_card' || category === 'debit';
  }

  function filterPayment1Options() {
    var payment1Select = document.getElementById('f-payment_type_id_1');
    if (!payment1Select) return;

    var options = payment1Select.querySelectorAll('option');
    options.forEach(function (option) {
      if (option.value === '') {
        option.hidden = false;
      } else {
        // Only show cash, credit_card, debit (not credit)
        var category = option.getAttribute('data-category');
        option.hidden = category === 'credit';
      }
    });
  }

  function filterPayment2Options() {
    var payment2Select = document.getElementById('f-payment_type_id_2');
    if (!payment2Select) return;

    var options = payment2Select.querySelectorAll('option');
    options.forEach(function (option) {
      if (option.value === '') {
        option.hidden = false;
      } else {
        // Only show credit category
        var category = option.getAttribute('data-category');
        option.hidden = category !== 'credit';
      }
    });
  }

  function updatePartialPaymentVisibility() {
    if (!partialPaymentField) return;
    var shouldShow = paymentModeInput.value === 'combined' && shouldShowPartialPayment();
    if (shouldShow) {
      partialPaymentField.classList.remove('installment-field-hidden');
      partialPaymentField.classList.add('installment-field-visible');
    } else {
      partialPaymentField.classList.add('installment-field-hidden');
      partialPaymentField.classList.remove('installment-field-visible');
    }
  }

  function updatePartialPayment2Visibility() {
    var partialPaymentField2 = document.getElementById('partial-payment-field-p2');
    if (!partialPaymentField2) return;
    var shouldShow = paymentModeInput.value === 'combined' && shouldShowPartialPayment2();
    if (shouldShow) {
      partialPaymentField2.classList.remove('installment-field-hidden');
      partialPaymentField2.classList.add('installment-field-visible');
    } else {
      partialPaymentField2.classList.add('installment-field-hidden');
      partialPaymentField2.classList.remove('installment-field-visible');
    }
  }

  function updatePayment1Installments() {
    var payment1Select = document.getElementById('f-payment_type_id_1');
    if (!payment1Select) return;

    var selectedOption = payment1Select.selectedOptions[0];
    var isCredit = selectedOption && selectedOption.value !== '' && selectedOption.getAttribute('data-category') === 'credit';

    // Show/hide installment fields for payment 1
    var installmentsRowP1 = document.getElementById('installments-payment1');
    var installmentsFieldP1 = document.getElementById('installments-field-p1');
    var installmentValueFieldP1 = document.getElementById('installment-value-field-p1');
    var dueDayFieldP1 = document.getElementById('due-day-field-p1');

    var fields = [installmentsRowP1, installmentsFieldP1, installmentValueFieldP1, dueDayFieldP1];
    fields.forEach(function(el) {
      if (el) {
        if (isCredit) {
          el.classList.remove('installment-field-hidden');
          el.classList.add('installment-field-visible');
        } else {
          el.classList.add('installment-field-hidden');
          el.classList.remove('installment-field-visible');
        }
      }
    });
  }

  function updatePayment2Installments() {
    var payment2Select = document.getElementById('f-payment_type_id_2');
    if (!payment2Select) return;

    var selectedOption = payment2Select.selectedOptions[0];
    var isCredit = selectedOption && selectedOption.value !== '' && selectedOption.getAttribute('data-category') === 'credit';

    // Show/hide installment fields for payment 2
    var installmentsRowP2 = document.getElementById('installments-payment2');
    var installmentsFieldP2 = document.getElementById('installments-field-p2');
    var installmentValueFieldP2 = document.getElementById('installment-value-field-p2');
    var dueDayFieldP2 = document.getElementById('due-day-field-p2');

    var fields = [installmentsRowP2, installmentsFieldP2, installmentValueFieldP2, dueDayFieldP2];
    fields.forEach(function(el) {
      if (el) {
        if (isCredit) {
          el.classList.remove('installment-field-hidden');
          el.classList.add('installment-field-visible');
        } else {
          el.classList.add('installment-field-hidden');
          el.classList.remove('installment-field-visible');
        }
      }
    });
  }

  function validateCombinedPayments() {
    var payment1 = document.getElementById('f-payment_type_id_1');
    var payment2 = document.getElementById('f-payment_type_id_2');
    if (!payment1 || !payment2) return;

    var val1 = payment1.value;
    var val2 = payment2.value;
    var payment2Field = payment2.closest('.field');

    if (val1 && val2 && val1 === val2) {
      payment2Field.classList.add('has-error');
    } else {
      payment2Field.classList.remove('has-error');
    }
  }

  // Toggle pill listeners
  togglePills.forEach(function (pill) {
    pill.addEventListener('click', function (e) {
      e.preventDefault();
      updatePaymentMode(this.dataset.mode);
    });
  });

  function recalc() {
    var subtotal = 0;
    Array.prototype.forEach.call(rows.querySelectorAll('.item-row'), function (row) {
      var option = row.querySelector('.item-product').selectedOptions[0];
      var qty = parseInt(row.querySelector('.item-qty').value, 10);
      var discount = parseCents(row.querySelector('.item-discount').value);
      var price = option && option.value ? parseCents(option.getAttribute('data-price')) : 0;
      var line = 0;
      if (valid(price) && valid(discount) && qty > 0) {
        line = price * qty - discount;
        var stock = option ? parseInt(option.getAttribute('data-stock'), 10) : NaN;
        row.querySelector('.item-qty').max = valid(stock) ? stock : '';
      }
      row.querySelector('.item-total').textContent = formatCents(line);
      subtotal += line;
    });

    var discount = parseCents(document.getElementById('f-discount').value);
    if (!valid(discount)) discount = 0;

    var payment = null;
    var pct = 0;

    if (paymentModeInput.value === 'single') {
      payment = document.getElementById('f-payment_type_id').selectedOptions[0];
      pct = payment && payment.value ? parseCents(payment.getAttribute('data-surcharge')) : 0;
    } else if (paymentModeInput.value === 'combined') {
      // In combined mode, surcharge applies only to payment 2 if it's credit
      payment = document.getElementById('f-payment_type_id_2').selectedOptions[0];
      if (payment && payment.value && payment.getAttribute('data-category') === 'credit') {
        pct = parseCents(payment.getAttribute('data-surcharge'));
      }
    }

    // Calculate surcharge base
    var surchargeBase = subtotal;
    if (paymentModeInput.value === 'combined') {
      // In combined mode: surcharge applies only to the remaining value (after payment 1)
      var partialPaymentValue = parseCents(document.getElementById('f-partial_payment').value);
      if (valid(partialPaymentValue) && partialPaymentValue > 0) {
        surchargeBase = Math.max(subtotal - partialPaymentValue, 0);
      }
    }

    // The surcharge applies over the base; the order discount comes off the final value.
    var addition = Math.round(surchargeBase * (valid(pct) ? pct : 0) / 10000);

    // For payment 2 reference in combined mode
    var payment2 = null;
    if (paymentModeInput.value === 'combined') {
      payment2 = document.getElementById('f-payment_type_id_2').selectedOptions[0];
    }

    document.getElementById('t-subtotal').textContent = formatCents(subtotal);
    if (document.getElementById('t-addition')) {
      document.getElementById('t-addition').textContent = formatCents(addition);
    }
    document.getElementById('t-discount').textContent = formatCents(discount);
    var total = Math.max(subtotal + addition - discount, 0);
    document.getElementById('t-total').textContent = formatCents(total);

    // Update step 2 totals
    var subtotalStep2 = document.getElementById('t-subtotal-step2');
    if (subtotalStep2) {
      subtotalStep2.textContent = formatCents(subtotal);
    }
    var additionStep2 = document.getElementById('t-addition-step2');
    if (additionStep2) {
      additionStep2.textContent = formatCents(addition);
    }
    var discountStep2 = document.getElementById('t-discount-step2');
    if (discountStep2) {
      discountStep2.textContent = formatCents(discount);
    }
    var totalStep2 = document.getElementById('t-total-step2');
    if (totalStep2) {
      totalStep2.textContent = formatCents(total);
    }

    // Update step 3 totals
    var subtotalStep3 = document.getElementById('t-subtotal-step3');
    if (subtotalStep3) {
      subtotalStep3.textContent = formatCents(subtotal);
    }
    var additionStep3 = document.getElementById('t-addition-step3');
    if (additionStep3) {
      additionStep3.textContent = formatCents(addition);
    }
    var discountStep3 = document.getElementById('t-discount-step3');
    if (discountStep3) {
      discountStep3.textContent = formatCents(discount);
    }
    var totalStep3 = document.getElementById('t-total-step3');
    if (totalStep3) {
      totalStep3.textContent = formatCents(total);
    }

    // Installments only exist for credit payments; the value shown is informational.
    var credit = payment && payment.value !== '' && payment.getAttribute('data-category') === 'credit';

    // Check if payment 2 is credit in combined mode
    if (paymentModeInput.value === 'combined' && payment2 && payment2.value !== '') {
      credit = credit || (payment2.getAttribute('data-category') === 'credit');
    }

    var installmentsInput = document.getElementById('f-installments');
    var installmentsRow = document.getElementById('installments-row');

    // Note: Row visibility is controlled by classes when payment type changes in event listener, not here

    if (installmentsInput) {
      installmentsInput.disabled = !credit || paymentModeInput.value !== 'single';
    }

    var dueDayInput = document.getElementById('f-due_day');
    if (dueDayInput) {
      dueDayInput.disabled = !credit || paymentModeInput.value !== 'single';
    }

    // Show/hide individual fields in installments row for single mode
    var installmentsField = document.getElementById('installments-field');
    var installmentValueField = document.getElementById('installment-value-field');
    var dueDayField = document.getElementById('due-day-field');

    // Note: visibility is controlled by classes (installment-field-hidden/visible), not setProperty

    // Suggests the day of the order (today); the user can change it.
    if (credit && dueDayInput && dueDayInput.value === '' && !dueDayInput.dataset.touched) {
      dueDayInput.value = new Date().getDate();
    }

    var n = parseInt(installmentsInput ? installmentsInput.value : 0, 10);
    var value = document.getElementById('t-installment');
    var hint = document.getElementById('t-installment-hint');

    if (credit && n >= 1 && value) {
      // Cents left over by the division go to the first installment.
      var base = Math.floor(total / n);
      var first = base + (total - base * n);
      value.value = formatCents(base);
      if (hint) {
        hint.textContent = first === base
          ? 'Só visual: valor final (após desconto e acréscimo) dividido pelas parcelas.'
          : 'Só visual: a 1ª parcela é de ' + formatCents(first) + ' (leva a sobra da divisão); as demais são de ' + formatCents(base) + '.';
      }
    } else if (value) {
      value.value = '—';
    }

    // Handle installments for combined payment mode
    if (paymentModeInput.value === 'combined') {
      // Calculate partial payment value once for use in both payments
      var partialPaymentValue = parseCents(document.getElementById('f-partial_payment').value);
      if (!valid(partialPaymentValue)) partialPaymentValue = 0;

      // Payment 1 installments
      var installmentsInputP1 = document.getElementById('f-installments-p1');
      var valueP1 = document.getElementById('t-installment-p1');
      var hintP1 = document.getElementById('t-installment-hint-p1');
      var payment1Select = document.getElementById('f-payment_type_id_1');
      var isCreditP1 = payment1Select && payment1Select.selectedOptions[0] && payment1Select.selectedOptions[0].getAttribute('data-category') === 'credit';

      if (isCreditP1 && installmentsInputP1) {
        var nP1 = parseInt(installmentsInputP1.value, 10);

        if (nP1 >= 1 && valueP1) {
          var baseP1 = Math.floor(partialPaymentValue / nP1);
          var firstP1 = baseP1 + (partialPaymentValue - baseP1 * nP1);
          valueP1.value = formatCents(baseP1);
          if (hintP1) {
            hintP1.textContent = firstP1 === baseP1
              ? 'Só visual: valor dividido pelas parcelas.'
              : 'Só visual: a 1ª parcela é de ' + formatCents(firstP1) + '; as demais são de ' + formatCents(baseP1) + '.';
          }
        } else if (valueP1) {
          valueP1.value = '—';
        }
      } else if (valueP1) {
        valueP1.value = '—';
      }

      // Payment 2 installments
      var installmentsInputP2 = document.getElementById('f-installments-p2');
      var valueP2 = document.getElementById('t-installment-p2');
      var hintP2 = document.getElementById('t-installment-hint-p2');
      var payment2Select = document.getElementById('f-payment_type_id_2');
      var dueDayP2 = document.getElementById('f-due_day-p2');
      var isCreditP2 = payment2Select && payment2Select.selectedOptions[0] && payment2Select.selectedOptions[0].getAttribute('data-category') === 'credit';

      // Fill due day for payment 2 if credit (like in single mode)
      if (isCreditP2 && dueDayP2 && dueDayP2.value === '' && !dueDayP2.dataset.touched) {
        dueDayP2.value = new Date().getDate();
      }

      if (isCreditP2 && installmentsInputP2) {
        var nP2 = parseInt(installmentsInputP2.value, 10);
        // For payment 2: use only the remaining value (after payment 1 and discount)
        var payment1Value = parseCents(document.getElementById('f-partial_payment').value);
        if (!valid(payment1Value)) payment1Value = 0;
        // remaining = total after payment 1 and discount
        var payment2Value = Math.max(total - payment1Value, 0);

        if (nP2 >= 1 && valueP2) {
          var baseP2 = Math.floor(payment2Value / nP2);
          var firstP2 = baseP2 + (payment2Value - baseP2 * nP2);
          valueP2.value = formatCents(baseP2);
          if (hintP2) {
            hintP2.textContent = firstP2 === baseP2
              ? 'Só visual: valor dividido pelas parcelas.'
              : 'Só visual: a 1ª parcela é de ' + formatCents(firstP2) + '; as demais são de ' + formatCents(baseP2) + '.';
          }
        } else if (valueP2) {
          valueP2.value = '—';
        }
      } else if (valueP2) {
        valueP2.value = '—';
      }
    }
  }

  document.getElementById('add-row').addEventListener('click', function () {
    rows.appendChild(template.content.cloneNode(true));
    recalc();
  });

  rows.addEventListener('click', function (event) {
    if (!event.target.classList.contains('remove-row')) return;
    var row = event.target.closest('.item-row');
    if (rows.querySelectorAll('.item-row').length > 1) {
      row.remove();
    } else {
      row.querySelector('.item-product').value = '';
      row.querySelector('.item-qty').value = '1';
      row.querySelector('.item-discount').value = '';
    }
    recalc();
  });

  document.getElementById('f-due_day').addEventListener('input', function (event) {
    event.target.dataset.touched = '1';
  });

  // Event listeners for combined payment mode due dates
  var dueDayP1 = document.getElementById('f-due_day-p1');
  if (dueDayP1) {
    dueDayP1.addEventListener('input', function (event) {
      event.target.dataset.touched = '1';
    });
  }

  var dueDayP2 = document.getElementById('f-due_day-p2');
  if (dueDayP2) {
    dueDayP2.addEventListener('input', function (event) {
      event.target.dataset.touched = '1';
    });
  }

  form.addEventListener('input', function (e) {
    if (e.target.id === 'f-payment_type_id_1' || e.target.id === 'f-payment_type_id_2') {
      // Don't recalc on input for select elements
      if (e.target.tagName !== 'SELECT') {
        recalc();
      }
    } else {
      recalc();
    }
  });

  form.addEventListener('change', function (e) {
    if (e.target.id === 'f-payment_mode') {
      // Payment mode changed - update UI and recalc
      console.log('Payment mode changed to:', e.target.value);
      updatePaymentMode(e.target.value);
      return;
    }
    if (e.target.id === 'f-payment_type_id') {
      // Single payment mode: payment type changed
      var selectedOption = e.target.selectedOptions[0];
      var isCredit = selectedOption && selectedOption.value !== '' && selectedOption.getAttribute('data-category') === 'credit';

      var installmentsField = document.getElementById('installments-field');
      var installmentValueField = document.getElementById('installment-value-field');
      var dueDayField = document.getElementById('due-day-field');
      var installmentsRow = document.getElementById('installments-row');

      var fields = [installmentsRow, installmentsField, installmentValueField, dueDayField];
      fields.forEach(function(el) {
        if (el) {
          if (isCredit) {
            el.classList.remove('installment-field-hidden');
            el.classList.add('installment-field-visible');
          } else {
            el.classList.add('installment-field-hidden');
            el.classList.remove('installment-field-visible');
          }
        }
      });

      recalc();
    }
    if (e.target.id === 'f-payment_type_id_1') {
      // Reset payment 2 when payment 1 changes
      var payment2Select = document.getElementById('f-payment_type_id_2');
      if (payment2Select) {
        payment2Select.value = '';
      }

      // Hide all payment 2 additional fields
      var payment2FieldsToHide = [
        'partial-payment-field-p2',
        'installments-payment2',
        'installments-field-p2',
        'installment-value-field-p2',
        'due-day-field-p2'
      ];
      payment2FieldsToHide.forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
          el.classList.add('installment-field-hidden');
          el.classList.remove('installment-field-visible');
        }
      });

      filterPayment2Options();
      updatePartialPaymentVisibility();
      updatePayment1Installments();
      validateCombinedPayments();
      recalc();
    }
    if (e.target.id === 'f-payment_type_id_2') {
      updatePayment2Installments();
      updatePartialPayment2Visibility();
      validateCombinedPayments();
      recalc();
    }
  });

  // Initial setup - hide all installment fields on page load
  function hideAllInstallmentFields() {
    var fields = [
      'installments-row', 'installments-field', 'installment-value-field', 'due-day-field',
      'installments-payment1', 'installments-field-p1', 'installment-value-field-p1', 'due-day-field-p1',
      'installments-payment2', 'installments-field-p2', 'installment-value-field-p2', 'due-day-field-p2'
    ];

    fields.forEach(function(id) {
      var el = document.getElementById(id);
      if (el) {
        el.classList.add('installment-field-hidden');
        el.classList.remove('installment-field-visible');
      }
    });
  }

  updatePaymentMode(paymentModeInput.value || 'single');
  updatePartialPaymentVisibility();
  updatePartialPayment2Visibility();
  hideAllInstallmentFields();
})();
