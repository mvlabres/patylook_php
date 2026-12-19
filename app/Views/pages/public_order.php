<?php
/**
 * @var \Patylook\Core\PageData $page
 * @var \Patylook\Core\View $view
 * @var \Patylook\Core\Formatter $fmt
 */
/** @var \Patylook\Dto\PublicOrder $o */
$o = $page->data['order'];
?>
<div class="section-head">
  <div>
    <h1>Pedido #<?= e($o->number) ?> <?= $view->partial('status_badge', ['status' => $o->status]) ?></h1>
    <?php if ($o->createdAt !== null): ?><p class="muted">Realizado em <?= e($fmt->date($o->createdAt)) ?></p><?php endif ?>
  </div>
</div>

<dl class="details public-details">
  <div><dt>Cliente</dt><dd><?= e($o->customerName) ?></dd></div>
  <?php if ($o->productNames !== []): ?><div><dt><?= count($o->productNames) > 1 ? 'Produtos' : 'Produto' ?></dt><dd><?= e(implode(', ', $o->productNames)) ?></dd></div><?php endif ?>
  <?php if ($o->downPaymentTypeName !== null): ?>
  <div><dt>Entrada</dt><dd><?= e($o->downPaymentTypeName) ?><?php if ($o->downPayment !== null): ?> — <?= e($fmt->money($o->downPayment)) ?><?php endif ?></dd></div>
  <?php endif ?>
  <div><dt>Forma de pagamento<?= $o->downPaymentTypeName !== null ? ' das parcelas' : '' ?></dt><dd><?= e($o->paymentTypeName) ?></dd></div>
</dl>

<?php if ($o->installments !== []): ?>
<h2>Parcelas</h2>
<div class="table-wrap installments-wrap">
<table class="installments-table public-table">
  <thead><tr><th>Parcela</th><th>Vencimento</th><th>Status</th><th>Pagamento</th><th class="num">Valor</th></tr></thead>
  <tbody>
  <?php foreach ($o->installments as $i): ?>
    <tr>
      <td class="c-number" data-label="Parcela"><?= e($i->number) ?>/<?= e($i->count) ?></td>
      <td class="c-due" data-label="Vencimento"><?= e($fmt->date($i->dueDate)) ?></td>
      <td class="c-status" data-label="Status"><?= $view->partial('status_badge', ['status' => $i->status]) ?></td>
      <td class="c-paid" data-label="Pagamento"><?= e($fmt->date($i->payDate)) ?></td>
      <td class="num c-amount" data-label="Valor"><?= e($fmt->money($i->amount)) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
  <tfoot>
    <tr>
      <th colspan="4">Total das parcelas</th>
      <td class="num c-amount" data-label="Valor"><?= e($fmt->money($o->installmentsTotal)) ?></td>
    </tr>
  </tfoot>
</table>
</div>
<?php endif ?>

<h2>Resumo</h2>
<dl class="totals">
  <div><dt>Subtotal</dt><dd><?= e($fmt->money($o->subtotal)) ?></dd></div>
  <div><dt>Acréscimo crediário</dt><dd><?= e($fmt->money($o->paymentAddition)) ?></dd></div>
  <div><dt>Desconto</dt><dd><?= e($fmt->money($o->discount)) ?></dd></div>
  <div class="grand"><dt>Total</dt><dd><?= e($fmt->money($o->total)) ?></dd></div>
</dl>
