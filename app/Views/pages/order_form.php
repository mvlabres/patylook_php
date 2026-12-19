<?php
/**
 * @var \Patylook\Core\PageData $page
 * @var \Patylook\Core\View $view
 */
/** @var \Patylook\Http\OrderDraft $form */
$form = $page->data['form'];
$errors = $page->errors;
$products = $page->data['products'];
$view->script('/static/js/order.js');
$view->script('/static/js/order-steps.js');
?>
<h1>Novo pedido</h1>

<!-- Progress Steps -->
<div class="order-steps">
  <div class="step active" id="step-1">
    <div class="step-number">1</div>
    <div class="step-label">Itens</div>
  </div>
  <div class="step-line"></div>
  <div class="step" id="step-2">
    <div class="step-number">2</div>
    <div class="step-label">Pagamento</div>
  </div>
  <div class="step-line"></div>
  <div class="step" id="step-3">
    <div class="step-number">3</div>
    <div class="step-label">Resumo</div>
  </div>
</div>

<form method="post" action="/orders" class="form" id="order-form">
  <?= $view->partial('csrf', ['csrf' => $page->csrf]) ?>
  <?= $view->partial('formerror', ['errors' => $errors]) ?>

  <!-- STEP 1: ITENS -->
  <div class="order-step-content" id="step-1-content" style="display: block;">
    <h2>Seleção de itens</h2>

    <div class="form-grid">
      <div class="field<?= isset($errors['customer_id']) ? ' has-error' : '' ?>">
        <label for="f-customer_id">Cliente</label>
        <select id="f-customer_id" name="customer_id" required>
          <option value="">Selecione</option>
          <?php foreach ($page->data['customers'] as $c): ?><option value="<?= e($c->id) ?>" <?= $c->id === $form->customerId ? 'selected' : '' ?>><?= e($c->name) ?> — <?= e($fmt->cpf($c->document)) ?></option><?php endforeach ?>
        </select>
        <?php if (isset($errors['customer_id'])): ?><small class="field-error"><?= e($errors['customer_id']) ?></small><?php endif ?>
      </div>
    </div>

    <h3>Itens do pedido</h3>
    <?php if (isset($errors['items'])): ?><div class="alert alert-error"><?= e($errors['items']) ?></div><?php endif ?>
    <?php if ($products === []): ?><div class="alert alert-error">Nenhum produto disponível: é preciso ter produto ativo, com estoque e preço vigente.</div><?php endif ?>
    <div class="table-wrap">
      <table class="items">
        <thead><tr><th>Produto</th><th>Qtd.</th><th>Desconto (R$)</th><th class="num">Total</th><th></th></tr></thead>
        <tbody id="item-rows">
          <?php foreach ($form->rows as $row): ?><?= $view->partial('order_row', ['products' => $products, 'productId' => $row->productId, 'quantity' => $row->quantity, 'discount' => $row->discount]) ?><?php endforeach ?>
        </tbody>
      </table>
    </div>
    <p><button type="button" class="btn" id="add-row">+ Adicionar item</button></p>

    <div class="form-grid">
      <div class="field<?= isset($errors['discount']) ? ' has-error' : '' ?>">
        <label for="f-discount">Desconto no pedido (R$)</label>
        <input id="f-discount" name="discount" type="text" inputmode="decimal" value="<?= e($form->discount) ?>" placeholder="0,00">
        <small class="hint">Abatido do valor final, depois do acréscimo da forma de pagamento.</small>
        <?php if (isset($errors['discount'])): ?><small class="field-error"><?= e($errors['discount']) ?></small><?php endif ?>
      </div>
      <div class="field">
        <label for="f-notes">Observações</label>
        <textarea id="f-notes" name="notes" rows="3" maxlength="2000"><?= e($form->notes) ?></textarea>
      </div>
    </div>

    <dl class="totals" id="totals">
      <div><dt>Subtotal</dt><dd id="t-subtotal">R$ 0,00</dd></div>
      <div><dt>Desconto no pedido</dt><dd id="t-discount">R$ 0,00</dd></div>
      <div class="grand"><dt>Total</dt><dd id="t-total">R$ 0,00</dd></div>
    </dl>

    <div class="form-actions">
      <button type="button" class="btn btn-primary" id="btn-next-step-1">Próximo: Pagamento</button>
      <a class="btn" href="/orders">Cancelar</a>
    </div>
  </div>

  <!-- STEP 2: PAGAMENTO -->
  <div class="order-step-content" id="step-2-content" style="display: none;">
    <h2>Forma de pagamento</h2>

    <!-- Payment mode toggle -->
    <div class="payment-mode-section">
      <input type="hidden" name="payment_mode" id="f-payment_mode" value="<?= e($form->paymentMode) ?>">
      <div class="toggle-pills">
        <button type="button" class="toggle-pill<?= $form->paymentMode === 'single' ? ' active' : '' ?>" data-mode="single">Uma forma de pagamento</button>
        <button type="button" class="toggle-pill<?= $form->paymentMode === 'combined' ? ' active' : '' ?>" data-mode="combined">Múltiplas formas de pagamento</button>
      </div>
    </div>

    <!-- Single payment mode -->
    <div class="payment-section" id="single-payment">
      <h3>Forma de pagamento</h3>
      <div class="form-grid">
        <div class="field<?= isset($errors['payment_type_id']) ? ' has-error' : '' ?>">
          <label for="f-payment_type_id">Forma de pagamento</label>
          <select id="f-payment_type_id" name="payment_type_id">
            <option value="">Selecione</option>
            <?php foreach ($page->data['paymentTypes'] as $t): ?><option value="<?= e($t->id) ?>" data-surcharge="<?= e($t->surchargePercent->decimal()) ?>" data-category="<?= e($t->category?->value ?? '') ?>"><?= e($t->name) ?><?= $t->surchargePercent->isZero() ? '' : ' (+' . e($fmt->percent($t->surchargePercent)) . ')' ?></option><?php endforeach ?>
          </select>
          <?php if (isset($errors['payment_type_id'])): ?><small class="field-error"><?= e($errors['payment_type_id']) ?></small><?php endif ?>
        </div>
      </div>

      <!-- Installments for single mode -->
      <div class="form-grid" id="installments-row" style="display: none;">
        <div class="field installment-field-hidden<?= isset($errors['installments']) ? ' has-error' : '' ?>" id="installments-field">
          <label for="f-installments">Parcelas</label>
          <input id="f-installments" name="installments" type="number" inputmode="numeric" min="1" max="<?= e(\Patylook\Models\Order::MAX_INSTALLMENTS) ?>" step="1" value="<?= e($form->installments) ?>" placeholder="Ex.: 3">
          <small class="hint">Pagamento no crédito: quantidade de parcelas (até <?= e(\Patylook\Models\Order::MAX_INSTALLMENTS) ?>).</small>
          <?php if (isset($errors['installments'])): ?><small class="field-error"><?= e($errors['installments']) ?></small><?php endif ?>
        </div>
        <div class="field installment-field-hidden" id="installment-value-field">
          <label for="t-installment">Valor de cada parcela</label>
          <input id="t-installment" type="text" value="—" readonly tabindex="-1">
          <small class="hint" id="t-installment-hint">Só visual: valor final (após desconto e acréscimo) dividido pelas parcelas.</small>
        </div>
        <div class="field installment-field-hidden<?= isset($errors['due_day']) ? ' has-error' : '' ?>" id="due-day-field">
          <label for="f-due_day">Vencimento</label>
          <input id="f-due_day" name="due_day" type="number" inputmode="numeric" min="1" max="<?= e(\Patylook\Models\Order::MAX_DUE_DAY) ?>" step="1" value="<?= e($form->dueDay) ?>" placeholder="Dia do mês">
          <small class="hint">Dia do mês de vencimento das parcelas; a primeira vence no mês seguinte ao do pedido. Em meses mais curtos vale o último dia.</small>
          <?php if (isset($errors['due_day'])): ?><small class="field-error"><?= e($errors['due_day']) ?></small><?php endif ?>
        </div>
      </div>
    </div>

    <!-- Combined payment mode: Payment 1 -->
    <div class="payment-section" id="payment-1-section">
      <h3>Valor de entrada</h3>
      <small class="hint" style="display: block; margin-bottom: 1rem;">Selecione a forma de pagamento para o valor de entrada (parcela inicial) do pedido.</small>
      <div class="form-grid">
        <div class="field<?= isset($errors['payment_type_id']) ? ' has-error' : '' ?>">
          <label for="f-payment_type_id_1">Forma de pagamento da entrada</label>
          <select id="f-payment_type_id_1" name="payment_type_id" data-combined="true">
            <option value="">Selecione</option>
            <?php foreach ($page->data['paymentTypes'] as $t): ?><option value="<?= e($t->id) ?>" data-surcharge="<?= e($t->surchargePercent->decimal()) ?>" data-category="<?= e($t->category?->value ?? '') ?>"><?= e($t->name) ?><?= $t->surchargePercent->isZero() ? '' : ' (+' . e($fmt->percent($t->surchargePercent)) . ')' ?></option><?php endforeach ?>
          </select>
          <?php if (isset($errors['payment_type_id'])): ?><small class="field-error"><?= e($errors['payment_type_id']) ?></small><?php endif ?>
        </div>
        <div class="field<?= isset($errors['partial_payment']) ? ' has-error' : '' ?>" id="partial-payment-field" style="<?= $form->paymentMode !== 'combined' ? 'display: none;' : '' ?>">
          <label for="f-partial_payment">Valor de entrada (R$)</label>
          <input id="f-partial_payment" name="partial_payment" type="text" inputmode="decimal" value="<?= e($form->partialPayment) ?>" placeholder="Informar o valor de entrada do pedido">
          <small class="hint">Valor de entrada: parcela inicial do pedido que será paga com a forma de pagamento acima.</small>
          <?php if (isset($errors['partial_payment'])): ?><small class="field-error"><?= e($errors['partial_payment']) ?></small><?php endif ?>
        </div>
      </div>

      <!-- Installments for Payment 1 -->
      <div class="form-grid" id="installments-payment1" style="<?= $form->paymentMode === 'combined' ? '' : 'display: none;' ?>">
        <div class="field installment-field-hidden" id="installments-field-p1">
          <label for="f-installments-p1">Parcelas</label>
          <input id="f-installments-p1" type="number" inputmode="numeric" min="1" max="<?= e(\Patylook\Models\Order::MAX_INSTALLMENTS) ?>" step="1" placeholder="Ex.: 3">
          <small class="hint">Pagamento no crédito: quantidade de parcelas (até <?= e(\Patylook\Models\Order::MAX_INSTALLMENTS) ?>).</small>
        </div>
        <div class="field installment-field-hidden" id="installment-value-field-p1">
          <label>Valor de cada parcela</label>
          <input id="t-installment-p1" type="text" value="—" readonly tabindex="-1">
          <small class="hint" id="t-installment-hint-p1">Só visual: valor dividido pelas parcelas.</small>
        </div>
        <div class="field installment-field-hidden" id="due-day-field-p1">
          <label for="f-due_day-p1">Vencimento</label>
          <input id="f-due_day-p1" type="number" inputmode="numeric" min="1" max="<?= e(\Patylook\Models\Order::MAX_DUE_DAY) ?>" step="1" placeholder="Dia do mês">
          <small class="hint">Dia do mês de vencimento das parcelas.</small>
        </div>
      </div>
    </div>

    <!-- Combined payment mode: Payment 2 -->
    <div class="payment-section" id="payment-2-section">
      <h3>Crediário (valor restante)</h3>
      <small class="hint" style="display: block; margin-bottom: 1rem;">O valor restante (após o valor de entrada) será parcelado em crédito.</small>
      <div class="form-grid">
        <div class="field<?= isset($errors['second_payment_type_id']) ? ' has-error' : '' ?>">
          <label for="f-payment_type_id_2">Forma de pagamento do crédito</label>
          <select id="f-payment_type_id_2" name="second_payment_type_id" data-combined="true">
            <option value="">Selecione</option>
            <?php foreach ($page->data['paymentTypes'] as $t): ?><option value="<?= e($t->id) ?>" data-surcharge="<?= e($t->surchargePercent->decimal()) ?>" data-category="<?= e($t->category?->value ?? '') ?>"><?= e($t->name) ?><?= $t->surchargePercent->isZero() ? '' : ' (+' . e($fmt->percent($t->surchargePercent)) . ')' ?></option><?php endforeach ?>
          </select>
          <small class="hint">Será utilizado apenas para crediário (categoria credit).</small>
          <?php if (isset($errors['second_payment_type_id'])): ?><small class="field-error"><?= e($errors['second_payment_type_id']) ?></small><?php endif ?>
        </div>
      </div>

      <!-- Installments for Payment 2 -->
      <div class="form-grid" id="installments-payment2" style="<?= $form->paymentMode === 'combined' ? '' : 'display: none;' ?>">
        <div class="field installment-field-hidden" id="installments-field-p2">
          <label for="f-installments-p2">Parcelas</label>
          <input id="f-installments-p2" name="installments" type="number" inputmode="numeric" min="1" max="<?= e(\Patylook\Models\Order::MAX_INSTALLMENTS) ?>" step="1" placeholder="Ex.: 3">
          <small class="hint">Pagamento no crédito: quantidade de parcelas (até <?= e(\Patylook\Models\Order::MAX_INSTALLMENTS) ?>).</small>
        </div>
        <div class="field installment-field-hidden" id="installment-value-field-p2">
          <label>Valor de cada parcela</label>
          <input id="t-installment-p2" type="text" value="—" readonly tabindex="-1">
          <small class="hint" id="t-installment-hint-p2">Só visual: valor dividido pelas parcelas.</small>
        </div>
        <div class="field installment-field-hidden" id="due-day-field-p2">
          <label for="f-due_day-p2">Vencimento</label>
          <input id="f-due_day-p2" name="due_day" type="number" inputmode="numeric" min="1" max="<?= e(\Patylook\Models\Order::MAX_DUE_DAY) ?>" step="1" placeholder="Dia do mês">
          <small class="hint">Dia do mês de vencimento das parcelas.</small>
        </div>
      </div>
    </div>

    <dl class="totals" id="totals-step2">
      <div><dt>Subtotal</dt><dd id="t-subtotal-step2">R$ 0,00</dd></div>
      <div><dt>Acréscimo do pagamento</dt><dd id="t-addition-step2">R$ 0,00</dd></div>
      <div><dt>Desconto no pedido</dt><dd id="t-discount-step2">R$ 0,00</dd></div>
      <div class="grand"><dt>Total</dt><dd id="t-total-step2">R$ 0,00</dd></div>
    </dl>

    <div class="form-actions">
      <button type="button" class="btn" id="btn-prev-step-2">Anterior: Itens</button>
      <button type="button" class="btn btn-primary" id="btn-next-step-2">Próximo: Resumo</button>
      <a class="btn" href="/orders">Cancelar</a>
    </div>
  </div>

  <!-- STEP 3: RESUMO -->
  <div class="order-step-content" id="step-3-content" style="display: none;">
    <h2>Resumo do pedido</h2>

    <div class="summary-section">
      <h3>Dados do cliente</h3>
      <p id="summary-customer">-</p>
    </div>

    <div class="summary-section">
      <h3>Itens do pedido</h3>
      <div id="summary-items">-</div>
    </div>

    <div class="summary-section">
      <h3>Forma de pagamento</h3>
      <p id="summary-payment">-</p>
    </div>

    <dl class="totals" id="totals-step3">
      <div><dt>Subtotal</dt><dd id="t-subtotal-step3">R$ 0,00</dd></div>
      <div><dt>Acréscimo do pagamento</dt><dd id="t-addition-step3">R$ 0,00</dd></div>
      <div><dt>Desconto no pedido</dt><dd id="t-discount-step3">R$ 0,00</dd></div>
      <div class="grand"><dt>Total</dt><dd id="t-total-step3">R$ 0,00</dd></div>
    </dl>

    <div class="form-actions">
      <button type="button" class="btn" id="btn-prev-step-3">Anterior: Pagamento</button>
      <button type="submit" class="btn btn-primary">Criar pedido</button>
      <a class="btn" href="/orders">Cancelar</a>
    </div>
  </div>
</form>

<template id="row-template">
  <?= $view->partial('order_row', ['products' => $products, 'productId' => 0, 'quantity' => '1', 'discount' => '']) ?>
</template>
