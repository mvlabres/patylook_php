<?php
/**
 * @var \Patylook\Core\PageData $page
 * @var \Patylook\Core\View $view
 * @var \Patylook\Core\Formatter $fmt
 */
/** @var \Patylook\Models\OrderInstallment $i */
$i = $page->data['installment'];
$errors = $page->errors;
$formStatus = $page->data['formStatus'];
$view->script('/static/js/installment.js');
?>
<div class="section-head">
  <h1>Parcela <?= e($i->installmentNumber) ?>/<?= e($i->installmentCount) ?> do pedido #<?= e($i->orderId) ?></h1>
  <a class="btn" href="/installments">Voltar</a>
</div>

<dl class="details">
  <div><dt>Pedido</dt><dd><a href="/orders/<?= e($i->orderId) ?>">#<?= e($i->orderId) ?></a> <?= $view->partial('status_badge', ['status' => $i->orderStatus]) ?></dd></div>
  <div><dt>Cliente</dt><dd><?= e($i->customerName) ?></dd></div>
  <div><dt>Parcela</dt><dd><?= e($i->installmentNumber) ?> de <?= e($i->installmentCount) ?></dd></div>
  <div><dt>Valor</dt><dd><?= e($fmt->money($i->amount)) ?></dd></div>
  <div><dt>Vencimento</dt><dd><?= e($fmt->date($i->dueDate)) ?></dd></div>
  <div><dt>Status</dt><dd><?= $view->partial('status_badge', ['status' => $i->status]) ?></dd></div>
  <div><dt>Data do pagamento</dt><dd><?= e($fmt->date($i->payDate)) ?></dd></div>
</dl>

<h2>Atualizar pagamento</h2>
<form method="post" action="/installments/<?= e($i->id) ?>" class="form" id="installment-form">
  <?= $view->partial('csrf', ['csrf' => $page->csrf]) ?>
  <?= $view->partial('formerror', ['errors' => $errors]) ?>
  <div class="form-grid">
    <div class="field<?= isset($errors['status']) ? ' has-error' : '' ?>">
      <label for="f-status">Status</label>
      <select id="f-status" name="status">
        <?php foreach (\Patylook\Models\InstallmentStatus::selectable() as $s): ?><option value="<?= e($s->value) ?>" <?= $formStatus === $s->value ? 'selected' : '' ?>><?= e($s->label()) ?></option><?php endforeach ?>
      </select>
      <small class="hint">"Atrasado" é definido pelo sistema: parcelas em aberto que passam do vencimento.</small>
      <?php if (isset($errors['status'])): ?><small class="field-error"><?= e($errors['status']) ?></small><?php endif ?>
    </div>
    <div class="field<?= isset($errors['pay_date']) ? ' has-error' : '' ?>" id="pay-date-field"<?= $formStatus === 'paid' ? '' : ' hidden' ?>>
      <label for="f-pay_date">Data do pagamento</label>
      <input id="f-pay_date" name="pay_date" type="date" value="<?= e($page->data['formPayDate']) ?>"<?= $formStatus === 'paid' ? '' : ' disabled' ?>>
      <?php if (isset($errors['pay_date'])): ?><small class="field-error"><?= e($errors['pay_date']) ?></small><?php endif ?>
    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">Salvar</button>
    <a class="btn" href="/installments">Cancelar</a>
  </div>
</form>
