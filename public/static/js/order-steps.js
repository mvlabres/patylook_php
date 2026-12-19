// Order form multi-step navigation
(function () {
  'use strict';

  const form = document.getElementById('order-form');
  if (!form) return;

  let currentStep = 1;
  const totalSteps = 3;

  function updateSteps() {
    // Update step indicators
    for (let i = 1; i <= totalSteps; i++) {
      const stepEl = document.getElementById(`step-${i}`);
      const contentEl = document.getElementById(`step-${i}-content`);

      if (i < currentStep) {
        stepEl.classList.remove('active');
        contentEl.style.display = 'none';
      } else if (i === currentStep) {
        stepEl.classList.add('active');
        contentEl.style.display = 'block';
      } else {
        stepEl.classList.remove('active');
        contentEl.style.display = 'none';
      }
    }
  }

  function validateStep1() {
    const customerId = document.getElementById('f-customer_id').value;
    const itemRows = document.querySelectorAll('#item-rows .item-row');
    let hasItems = false;

    itemRows.forEach(row => {
      if (row.querySelector('.item-product').value) {
        hasItems = true;
      }
    });

    if (!customerId) {
      alert('Por favor, selecione um cliente');
      return false;
    }

    if (!hasItems) {
      alert('Por favor, adicione pelo menos um item ao pedido');
      return false;
    }

    return true;
  }

  function validateStep2() {
    const paymentMode = document.getElementById('f-payment_mode').value;

    if (paymentMode === 'single') {
      const paymentType = document.getElementById('f-payment_type_id').value;
      if (!paymentType) {
        alert('Por favor, selecione uma forma de pagamento');
        return false;
      }
    } else if (paymentMode === 'combined') {
      const payment1 = document.getElementById('f-payment_type_id_1').value;
      const payment2 = document.getElementById('f-payment_type_id_2').value;

      if (!payment1) {
        alert('Por favor, selecione a primeira forma de pagamento');
        return false;
      }
      if (!payment2) {
        alert('Por favor, selecione a segunda forma de pagamento');
        return false;
      }
      if (payment1 === payment2) {
        alert('As duas formas de pagamento devem ser diferentes');
        return false;
      }
    }

    return true;
  }

  function updateSummary() {
    // Update customer summary
    const customerId = document.getElementById('f-customer_id').value;
    const customerSelect = document.getElementById('f-customer_id');
    const selectedOption = customerSelect.options[customerSelect.selectedIndex];
    document.getElementById('summary-customer').textContent = selectedOption.text || '-';

    // Update items summary
    const itemRows = document.querySelectorAll('#item-rows .item-row');
    let itemsHtml = '<ul>';
    let hasItems = false;

    itemRows.forEach(row => {
      const productId = row.querySelector('.item-product').value;
      if (productId) {
        hasItems = true;
        const productSelect = row.querySelector('.item-product');
        const productOption = productSelect.options[productSelect.selectedIndex];
        const qty = row.querySelector('.item-qty').value;
        const total = row.querySelector('.item-total').textContent;
        itemsHtml += `<li>${productOption.text} - Qty: ${qty} - ${total}</li>`;
      }
    });

    itemsHtml += '</ul>';
    document.getElementById('summary-items').innerHTML = hasItems ? itemsHtml : '-';

    // Update payment summary
    const paymentMode = document.getElementById('f-payment_mode').value;
    let paymentSummary = '';

    if (paymentMode === 'single') {
      const paymentType = document.getElementById('f-payment_type_id').value;
      const paymentSelect = document.getElementById('f-payment_type_id');
      const paymentOption = paymentSelect.options[paymentSelect.selectedIndex];
      paymentSummary = paymentOption.text || '-';
    } else {
      const payment1 = document.getElementById('f-payment_type_id_1').value;
      const payment2 = document.getElementById('f-payment_type_id_2').value;
      const payment1Select = document.getElementById('f-payment_type_id_1');
      const payment2Select = document.getElementById('f-payment_type_id_2');
      const payment1Option = payment1Select.options[payment1Select.selectedIndex];
      const payment2Option = payment2Select.options[payment2Select.selectedIndex];

      paymentSummary = `<ul>
        <li>${payment1Option.text || '-'}</li>
        <li>${payment2Option.text || '-'}</li>
      </ul>`;
    }

    document.getElementById('summary-payment').innerHTML = paymentSummary;

    // Update totals in step 3
    const subtotal = document.getElementById('t-subtotal').textContent;
    const addition = document.getElementById('t-addition').textContent;
    const discount = document.getElementById('t-discount').textContent;
    const total = document.getElementById('t-total').textContent;

    document.getElementById('t-subtotal-step3').textContent = subtotal;
    document.getElementById('t-addition-step3').textContent = addition;
    document.getElementById('t-discount-step3').textContent = discount;
    document.getElementById('t-total-step3').textContent = total;
  }

  function goToStep(step) {
    if (step < 1 || step > totalSteps) return;

    if (step > currentStep) {
      // Going forward - validate
      if (currentStep === 1 && !validateStep1()) return;
      if (currentStep === 2 && !validateStep2()) return;
    } else if (step < currentStep && currentStep === 2) {
      // Going back from step 2 to step 1 - reset all payment fields
      resetPaymentStep();
    }

    currentStep = step;
    updateSteps();

    if (currentStep === 2) {
      // Reset payment fields when entering step 2
      const paymentTypeId = document.getElementById('f-payment_type_id');
      const paymentTypeId1 = document.getElementById('f-payment_type_id_1');
      const paymentTypeId2 = document.getElementById('f-payment_type_id_2');
      const paymentMode = document.getElementById('f-payment_mode');

      if (paymentTypeId) paymentTypeId.value = '';
      if (paymentTypeId1) paymentTypeId1.value = '';
      if (paymentTypeId2) paymentTypeId2.value = '';

      // Set payment mode to 'single' and trigger change event to update UI
      if (paymentMode) {
        paymentMode.value = 'single';
        // Dispatch change event to trigger order.js update
        const changeEvent = new Event('change', { bubbles: true });
        paymentMode.dispatchEvent(changeEvent);
      }

      // Copy totals to step 2 (use setTimeout to ensure order.js has updated)
      setTimeout(() => {
        const subtotal = document.getElementById('t-subtotal')?.textContent || 'R$ 0,00';
        const addition = document.getElementById('t-addition')?.textContent || 'R$ 0,00';
        const discount = document.getElementById('t-discount')?.textContent || 'R$ 0,00';
        const total = document.getElementById('t-total')?.textContent || 'R$ 0,00';

        const subtotalEl = document.getElementById('t-subtotal-step2');
        const additionEl = document.getElementById('t-addition-step2');
        const discountEl = document.getElementById('t-discount-step2');
        const totalEl = document.getElementById('t-total-step2');

        if (subtotalEl) subtotalEl.textContent = subtotal;
        if (additionEl) additionEl.textContent = addition;
        if (discountEl) discountEl.textContent = discount;
        if (totalEl) totalEl.textContent = total;
      }, 100);
    } else if (currentStep === 3) {
      updateSummary();
    }

    // Scroll to top
    window.scrollTo(0, 0);
  }

  function resetPaymentStep() {
    // Reset payment mode
    const paymentMode = document.getElementById('f-payment_mode');
    if (paymentMode) paymentMode.value = 'single';

    // Reset single payment fields
    const paymentTypeId = document.getElementById('f-payment_type_id');
    const installments = document.getElementById('f-installments');
    const dueDay = document.getElementById('f-due_day');

    if (paymentTypeId) paymentTypeId.value = '';
    if (installments) installments.value = '';
    if (dueDay) {
      dueDay.value = '';
      dueDay.dataset.touched = '';
    }

    // Reset combined payment fields
    const paymentTypeId1 = document.getElementById('f-payment_type_id_1');
    const paymentTypeId2 = document.getElementById('f-payment_type_id_2');
    const installmentsP1 = document.getElementById('f-installments-p1');
    const installmentsP2 = document.getElementById('f-installments-p2');
    const dueDayP1 = document.getElementById('f-due_day-p1');
    const dueDayP2 = document.getElementById('f-due_day-p2');
    const partialPayment = document.getElementById('f-partial_payment');

    if (paymentTypeId1) paymentTypeId1.value = '';
    if (paymentTypeId2) paymentTypeId2.value = '';
    if (installmentsP1) installmentsP1.value = '';
    if (installmentsP2) installmentsP2.value = '';
    if (dueDayP1) dueDayP1.value = '';
    if (dueDayP2) dueDayP2.value = '';
    if (partialPayment) partialPayment.value = '';

    // Reset display of all payment-related fields
    const fieldsToHide = [
      'partial-payment-field',
      'partial-payment-field-p2',
      'installments-row', 'installments-field', 'installment-value-field', 'due-day-field',
      'installments-field-p1', 'installment-value-field-p1', 'due-day-field-p1',
      'installments-field-p2', 'installment-value-field-p2', 'due-day-field-p2',
      'installments-payment1', 'installments-payment2'
    ];

    fieldsToHide.forEach(function(id) {
      const el = document.getElementById(id);
      if (el) {
        el.classList.add('installment-field-hidden');
        el.classList.remove('installment-field-visible');
      }
    });
  }

  // Button listeners
  document.getElementById('btn-next-step-1')?.addEventListener('click', () => goToStep(2));
  document.getElementById('btn-prev-step-2')?.addEventListener('click', () => goToStep(1));
  document.getElementById('btn-next-step-2')?.addEventListener('click', () => goToStep(3));
  document.getElementById('btn-prev-step-3')?.addEventListener('click', () => goToStep(2));

  // Click on step numbers to navigate
  for (let i = 1; i <= currentStep; i++) {
    document.getElementById(`step-${i}`)?.addEventListener('click', () => {
      if (i <= currentStep) goToStep(i);
    });
  }

  // Initialize
  updateSteps();
})();
