<?php
/**
 * @var \Patylook\Core\PageData $page
 * @var \Patylook\Core\View $view
 * @var \Patylook\Core\Formatter $fmt
 */
/** @var \Patylook\Dto\PaidInstallmentReport $report */
$report = $page->data['report'];
$gainClass = static fn (\Patylook\Models\Money $gain): string => 'num gain c-gain' . ($gain->isNegative() ? ' loss' : '');
?>
<div class="section-head">
  <h1>Parcelas pagas</h1>
</div>

<form method="get" action="/installments/paid" class="search">
  <label for="paid-from">De</label>
  <input type="date" id="paid-from" name="start_date" value="<?= e($page->data['startDate']) ?>" aria-label="Pagamento a partir de">
  <label for="paid-to">até</label>
  <input type="date" id="paid-to" name="end_date" value="<?= e($page->data['endDate']) ?>" aria-label="Pagamento até">
  <button class="btn" type="submit">Filtrar</button>
</form>

<?php if ($report->page->items !== []): ?>
<div class="table-wrap installments-wrap">
<table class="installments-table paid-table">
  <thead><tr><th>Pedido</th><th>Cliente</th><th>Parcela</th><th>Pagamento</th><th class="num">Valor</th><th class="num">Custo</th><th class="num">Ganho</th></tr></thead>
  <tbody>
  <?php foreach ($report->page->items as $p): ?>
    <?php $i = $p->installment ?>
    <tr>
      <td class="c-order" data-label="Pedido"><a href="/orders/<?= e($i->orderId) ?>">#<?= e($i->orderId) ?></a></td>
      <td class="c-customer"><?= e($i->customerName) ?></td>
      <td class="c-number" data-label="Parcela"><a href="/installments/<?= e($i->id) ?>"><?= e($i->installmentNumber) ?>/<?= e($i->installmentCount) ?></a></td>
      <td class="c-paid" data-label="Pagamento"><?= e($fmt->date($i->payDate)) ?></td>
      <td class="num c-amount" data-label="Valor"><?= e($fmt->money($i->amount)) ?></td>
      <td class="num c-cost" data-label="Custo"><?= e($fmt->money($p->cost())) ?></td>
      <td class="<?= $gainClass($p->gain()) ?>" data-label="Ganho"><?= e($fmt->money($p->gain())) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
  <tfoot>
    <tr>
      <th colspan="4">Total de <?= e($report->page->total) ?> parcela(s)<?= $page->data['pager']->pages > 1 ? ' (todas as páginas)' : '' ?></th>
      <td class="num c-amount" data-label="Valor"><?= e($fmt->money($report->amount)) ?></td>
      <td class="num c-cost" data-label="Custo"><?= e($fmt->money($report->cost)) ?></td>
      <td class="<?= $gainClass($report->gain) ?>" data-label="Ganho"><?= e($fmt->money($report->gain)) ?></td>
    </tr>
  </tfoot>
</table>
</div>
<?= $view->partial('pagination', ['pager' => $page->data['pager']]) ?>
<?php else: ?>
<p class="empty">Nenhuma parcela paga no período.</p>
<?php endif ?>
