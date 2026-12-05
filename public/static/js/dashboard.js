(function () {
  'use strict';

  var input = document.getElementById('period-start');
  if (!input) return;

  var indicator = document.getElementById('loading-indicator');
  var openOrdersEl = document.getElementById('open-orders');
  var completedOrdersEl = document.getElementById('completed-orders');
  var completedTotalEl = document.getElementById('completed-total');
  var lowStockCardEl = document.getElementById('low-stock-card');
  var lowStockEl = document.getElementById('low-stock');
  var containerEl = document.getElementById('recent-orders-container');

  function renderOrders(orders) {
    if (orders.length > 0) {
      var html = '<div class="table-wrap"><table>' +
        '<thead><tr><th>#</th><th>Data</th><th>Cliente</th><th>Status</th><th class="num">Total</th></tr></thead>' +
        '<tbody>';
      orders.forEach(function (order) {
        html += '<tr>' +
          '<td><a href="/orders/' + order.id + '">#' + order.id + '</a></td>' +
          '<td>' + order.createdAt + '</td>' +
          '<td>' + order.customerName + '</td>' +
          '<td><span class="badge badge-' + order.status + '">' + order.status + '</span></td>' +
          '<td class="num">' + order.total + '</td>' +
          '</tr>';
      });
      html += '</tbody></table></div>';
      containerEl.innerHTML = html;
    } else {
      containerEl.innerHTML = '<p class="empty">Nenhum pedido ainda.</p>';
    }
  }

  function updateDashboard(date) {
    indicator.hidden = false;

    fetch('/dashboard/data?from=' + encodeURIComponent(date), {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' }
    })
      .then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.json();
      })
      .then(function (data) {
        openOrdersEl.textContent = data.summary.openOrders;
        completedOrdersEl.textContent = data.summary.completedOrders;
        completedTotalEl.textContent = data.summary.completedTotal.formatted;

        if (data.lowStock > 0) {
          lowStockCardEl.classList.add('card-warn');
        } else {
          lowStockCardEl.classList.remove('card-warn');
        }
        lowStockEl.textContent = data.lowStock;

        renderOrders(data.recentOrders);

        indicator.hidden = true;
      })
      .catch(function (error) {
        console.error('Error updating dashboard:', error);
        indicator.hidden = true;
      });
  }

  input.addEventListener('change', function () {
    updateDashboard(input.value);
  });
})();
