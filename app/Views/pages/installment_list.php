<?php
/**
 * @var \Patylook\Core\PageData $page
 * @var \Patylook\Core\View $view
 * @var \Patylook\Core\Formatter $fmt
 */
$installments = $page->data['installments'];
$status = $page->data['status'];
?>
<div class="section-head">
  <h1>Parcelas</h1>
</div>

<form method="get" action="/installments" class="search">
  <input type="search" name="order" value="<?= e($page->data['order']) ?>" placeholder="Nº do pedido" inputmode="numeric">
  <input type="search" name="customer" value="<?= e($page->data['customer']) ?>" placeholder="Nome do cliente">
  <input type="date" name="start_date" value="<?= e($page->data['startDate']) ?>">
  <input type="date" name="end_date" value="<?= e($page->data['endDate']) ?>">
  <select name="status">
    <option value="">Todos os status</option>
    <?php foreach (\Patylook\Models\InstallmentStatus::cases() as $s): ?><option value="<?= e($s->value) ?>" <?= $status === $s->value ? 'selected' : '' ?>><?= e($s->label()) ?></option><?php endforeach ?>
  </select>
  <button class="btn" type="submit">Filtrar</button>
</form>

<?php if ($installments !== []): ?>
<div class="table-wrap installments-wrap">
<table class="installments-table">
  <thead><tr><th>Vencimento</th><th>Pedido</th><th>Cliente</th><th>Parcela</th><th>Status</th><th>Pagamento</th><th class="num">Valor</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($installments as $i): ?>
    <tr>
      <td class="c-due" data-label="Vencimento"><?= e($fmt->date($i->dueDate)) ?></td>
      <td class="c-order" data-label="Pedido"><a href="/orders/<?= e($i->orderId) ?>">#<?= e($i->orderId) ?></a></td>
      <td class="c-customer"><?= e($i->customerName) ?></td>
      <td class="c-number" data-label="Parcela"><?= e($i->installmentNumber) ?>/<?= e($i->installmentCount) ?></td>
      <td class="c-status"><?= $view->partial('status_badge', ['status' => $i->status]) ?></td>
      <td class="c-paid" data-label="Pagamento"><?= e($fmt->date($i->payDate)) ?></td>
      <td class="num c-amount" data-label="Valor"><?= e($fmt->money($i->amount)) ?></td>
      <td class="actions"><a href="/installments/<?= e($i->id) ?>">Detalhes</a></td>
    </tr>
  <?php endforeach ?>
  </tbody>
  <tfoot>
    <tr>
      <td colspan="6" style="text-align: right; font-weight: bold;">Total:</td>
      <td class="num" style="font-weight: bold;"><?= e($fmt->money($page->data['totalAmount'])) ?></td>
      <td></td>
    </tr>
  </tfoot>
</table>
</div>
<?= $view->partial('pagination', ['pager' => $page->data['pager']]) ?>
<?php else: ?>
<p class="empty">Nenhuma parcela encontrada.</p>
<?php endif ?>
