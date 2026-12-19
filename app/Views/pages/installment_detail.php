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
/** @var list<\Patylook\Models\OrderInstallment> $plan */
$plan = $page->data['plan'];
/** @var ?\Patylook\Models\OrderInstallment $pending */
$pending = $page->data['pendingBefore'];
$locked = $pending !== null;
$lock = $locked ? ' disabled' : '';
$view->script('/static/js/installment.js');
?>
<div class="section-head installment-head">
  <h1>Parcela <?= e($i->installmentNumber) ?>/<?= e($i->installmentCount) ?> do pedido #<?= e($i->orderId) ?></h1>
  <a class="btn" href="/installments">Voltar</a>
</div>

<dl class="details installment-details">
  <div class="d-order"><dt>Pedido</dt><dd><a href="/orders/<?= e($i->orderId) ?>">#<?= e($i->orderId) ?></a> <?= $view->partial('status_badge', ['status' => $i->orderStatus]) ?></dd></div>
  <div class="d-customer"><dt>Cliente</dt><dd><?= e($i->customerName) ?></dd></div>
  <div class="d-number"><dt>Parcela</dt><dd><?= e($i->installmentNumber) ?> de <?= e($i->installmentCount) ?></dd></div>
  <div class="d-amount"><dt>Valor</dt><dd><?= e($fmt->money($i->amount)) ?></dd></div>
  <div class="d-due"><dt>Vencimento</dt><dd><?= e($fmt->date($i->dueDate)) ?></dd></div>
  <div class="d-status"><dt>Status</dt><dd><?= $view->partial('status_badge', ['status' => $i->status]) ?></dd></div>
  <div class="d-paid"><dt>Data do pagamento</dt><dd><?= e($fmt->date($i->payDate)) ?></dd></div>
</dl>

<h2>Parcelas do pedido</h2>
<div class="table-wrap installments-wrap">
<table id="installment-plan" class="plan-table">
  <thead><tr><th>Parcela</th><th>Vencimento</th><th>Status</th><th>Pago em</th><th class="num">Valor</th></tr></thead>
  <tbody>
  <?php foreach ($plan as $p): ?>
    <tr<?= $p->id === $i->id ? ' class="current" data-current' : '' ?> data-number="<?= e($p->installmentNumber) ?>"<?= $p->status === \Patylook\Models\InstallmentStatus::Paid ? ' data-paid' : '' ?>>
      <td class="c-number" data-label="Parcela"><?php if ($p->id === $i->id): ?><strong><?= e($p->installmentNumber) ?>/<?= e(count($plan)) ?></strong><?php else: ?><a href="/installments/<?= e($p->id) ?>"><?= e($p->installmentNumber) ?>/<?= e(count($plan)) ?></a><?php endif ?></td>
      <td class="c-due" data-label="Vencimento"><?= e($fmt->date($p->dueDate)) ?></td>
      <td class="c-status" data-label="Status"><?= $view->partial('status_badge', ['status' => $p->status]) ?></td>
      <td class="c-paid" data-label="Pago em"><?= e($fmt->date($p->payDate)) ?></td>
      <td class="num c-amount" data-label="Valor" data-cents="<?= e($p->amount->cents) ?>"><?= e($fmt->money($p->amount)) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
</div>

<h2>Atualizar pagamento</h2>
<?php if ($locked): ?>
<div class="alert alert-error">Esta parcela só pode ser paga depois da parcela <?= e($pending->installmentNumber) ?>/<?= e($i->installmentCount) ?>. <a href="/installments/<?= e($pending->id) ?>">Ir para a parcela <?= e($pending->installmentNumber) ?></a></div>
<?php endif ?>
<form method="post" action="/installments/<?= e($i->id) ?>" class="form" id="installment-form"<?= $locked ? ' data-locked' : '' ?>>
  <?= $view->partial('csrf', ['csrf' => $page->csrf]) ?>
  <?= $view->partial('formerror', ['errors' => $errors]) ?>
  <div class="form-grid">
    <div class="field<?= isset($errors['status']) ? ' has-error' : '' ?>">
      <label for="f-status">Status</label>
      <select id="f-status" name="status"<?= $lock ?>>
        <?php foreach (\Patylook\Models\InstallmentStatus::selectable() as $s): ?><option value="<?= e($s->value) ?>" <?= $formStatus === $s->value ? 'selected' : '' ?>><?= e($s->label()) ?></option><?php endforeach ?>
      </select>
      <small class="hint">"Atrasado" é definido pelo sistema: parcelas em aberto que passam do vencimento.</small>
      <?php if (isset($errors['status'])): ?><small class="field-error"><?= e($errors['status']) ?></small><?php endif ?>
    </div>
    <div class="field<?= isset($errors['amount']) ? ' has-error' : '' ?>">
      <label for="f-amount">Valor</label>
      <input id="f-amount" name="amount" type="text" inputmode="decimal" value="<?= e($page->data['formAmount']) ?>" required<?= $lock ?>>
      <?php if ($i->installmentNumber < $i->installmentCount): ?><small class="hint">Ao alterar o valor, o saldo devedor é dividido em partes iguais entre as parcelas seguintes em aberto.</small><?php endif ?>
      <?php if (isset($errors['amount'])): ?><small class="field-error"><?= e($errors['amount']) ?></small><?php endif ?>
    </div>
    <div class="field<?= isset($errors['pay_date']) ? ' has-error' : '' ?>" id="pay-date-field"<?= $formStatus === 'paid' ? '' : ' hidden' ?>>
      <label for="f-pay_date">Data do pagamento</label>
      <input id="f-pay_date" name="pay_date" type="date" value="<?= e($page->data['formPayDate']) ?>"<?= $formStatus === 'paid' && !$locked ? '' : ' disabled' ?>>
      <?php if (isset($errors['pay_date'])): ?><small class="field-error"><?= e($errors['pay_date']) ?></small><?php endif ?>
    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary"<?= $lock ?>>Salvar</button>
    <a class="btn" href="/installments">Cancelar</a>
  </div>
</form>
