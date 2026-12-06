<?php
/**
 * @var \Patylook\Core\PageData $page
 * @var \Patylook\Core\View $view
 * @var \Patylook\Core\Formatter $fmt
 */
$orders = $page->data['orders'];
$status = $page->data['status'];
/** @var \Patylook\Dto\OrderTotals $totals */
$totals = $page->data['totals'];
$gainClass = static fn (\Patylook\Models\Money $profit): string => 'num gain' . ($profit->isNegative() ? ' loss' : '');
$view->script('/static/js/order_whatsapp.js');
?>
<div class="section-head">
  <h1>Pedidos</h1>
  <a class="btn btn-primary" href="/orders/new">Novo pedido</a>
</div>

<form method="get" action="/orders" class="search">
  <input type="search" name="q" value="<?= e($page->data['query']) ?>" placeholder="Buscar por cliente ou nº do pedido">
  <select name="status">
    <option value="">Todos os status</option>
    <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Aberto</option>
    <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Concluído</option>
    <option value="canceled" <?= $status === 'canceled' ? 'selected' : '' ?>>Cancelado</option>
  </select>
  <label for="order-from">De</label>
  <input type="date" id="order-from" name="from" value="<?= e($page->data['from']) ?>" aria-label="Pedidos criados a partir de">
  <label for="order-to">até</label>
  <input type="date" id="order-to" name="to" value="<?= e($page->data['to']) ?>" aria-label="Pedidos criados até">
  <button class="btn" type="submit">Filtrar</button>
</form>

<?php if ($orders !== []): ?>
<div class="table-wrap">
<table>
  <thead><tr><th>#</th><th>Data</th><th>Cliente</th><th>Pagamento</th><th>Atendente</th><th>Status</th><th class="num">Total</th><th class="num">Custo</th><th class="num">Ganho</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($orders as $o): ?>
    <tr>
      <td><a href="/orders/<?= e($o->id) ?>">#<?= e($o->id) ?></a></td>
      <td><?= e($fmt->datetime($o->createdAt)) ?></td>
      <td><?= e($o->customerName) ?></td>
      <td><?= e($o->paymentTypeName) ?></td>
      <td><?= e($o->userName) ?></td>
      <td><?= $view->partial('status_badge', ['status' => $o->status]) ?></td>
      <td class="num"><?= e($fmt->money($o->total)) ?></td>
      <td class="num"><?= e($fmt->money($o->cost)) ?></td>
      <td class="<?= $gainClass($o->profit()) ?>"><?= e($fmt->money($o->profit())) ?></td>
      <td class="actions"><?php if ($o->status === \Patylook\Models\OrderStatus::Completed): ?><button type="button" class="btn btn-small btn-whatsapp-inline" data-whatsapp-order="<?= e($o->id) ?>" aria-label="Enviar resumo do pedido <?= e($o->id) ?> por WhatsApp">WhatsApp</button><?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
  <tfoot>
    <tr>
      <th colspan="6">Total de <?= e($page->data['pager']->total) ?> pedido(s)<?= $page->data['pager']->pages > 1 ? ' (todas as páginas)' : '' ?></th>
      <td class="num"><?= e($fmt->money($totals->total)) ?></td>
      <td class="num"><?= e($fmt->money($totals->cost)) ?></td>
      <td class="<?= $gainClass($totals->profit()) ?>"><?= e($fmt->money($totals->profit())) ?></td>
      <td></td>
    </tr>
  </tfoot>
</table>
</div>
<?= $view->partial('pagination', ['pager' => $page->data['pager']]) ?>
<?= $view->partial('whatsapp_dialog') ?>
<?php else: ?>
<p class="empty">Nenhum pedido encontrado.</p>
<?php endif ?>
