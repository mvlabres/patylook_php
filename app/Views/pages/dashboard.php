<?php
/**
 * @var \Patylook\Core\PageData $page
 * @var \Patylook\Core\View $view
 * @var \Patylook\Core\Formatter $fmt
 */
/** @var \Patylook\Dto\Dashboard $d */
$d = $page->data['dashboard'];
?>
<h1>Painel</h1>
<div class="dashboard-header">
  <label for="period-start">De</label>
  <input type="date" id="period-start" value="<?= e($d->periodStart->format('Y-m-d')) ?>" class="period-input">
  <label for="period-end">até</label>
  <input type="date" id="period-end" value="<?= e($d->periodEnd->format('Y-m-d')) ?>" class="period-input">
  <span id="loading-indicator" class="loading-indicator" hidden>Carregando…</span>
  <span id="error-indicator" class="error-indicator" hidden></span>
</div>

<div class="cards" id="dashboard-cards">
  <div class="card"><span class="card-label">Pedidos abertos</span><span class="card-value" id="open-orders"><?= e($d->summary->openOrders) ?></span></div>
  <div class="card"><span class="card-label">Pedidos concluídos</span><span class="card-value" id="completed-orders"><?= e($d->summary->completedOrders) ?></span></div>
  <div class="card"><span class="card-label">Total concluído</span><span class="card-value" id="completed-total"><?= e($fmt->money($d->summary->completedTotal)) ?></span></div>
  <div class="card <?= $d->lowStock > 0 ? 'card-warn' : '' ?>" id="low-stock-card"><span class="card-label">Produtos com estoque baixo</span><span class="card-value" id="low-stock"><?= e($d->lowStock) ?></span></div>
</div>

<div class="section-head">
  <h2>Pedidos recentes</h2>
  <a class="btn btn-primary" href="/orders/new">Novo pedido</a>
</div>
<div id="recent-orders-container">
<?php if ($d->recentOrders !== []): ?>
<div class="table-wrap">
<table>
  <thead><tr><th>#</th><th>Data</th><th>Cliente</th><th>Status</th><th class="num">Total</th></tr></thead>
  <tbody id="recent-orders-tbody">
  <?php foreach ($d->recentOrders as $o): ?>
    <tr>
      <td><a href="/orders/<?= e($o->id) ?>">#<?= e($o->id) ?></a></td>
      <td><?= e($fmt->datetime($o->createdAt)) ?></td>
      <td><?= e($o->customerName) ?></td>
      <td><?= $view->partial('status_badge', ['status' => $o->status]) ?></td>
      <td class="num"><?= e($fmt->money($o->total)) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
</div>
<?php else: ?>
<p class="empty" id="empty-state">Nenhum pedido ainda.</p>
<?php endif ?>
</div>
<?php $view->script('/static/js/dashboard.js'); ?>
