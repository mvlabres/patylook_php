(function () {
  'use strict';

  var inputStart = document.getElementById('period-start');
  var inputEnd = document.getElementById('period-end');
  if (!inputStart || !inputEnd) return;

  var indicator = document.getElementById('loading-indicator');
  var errorIndicator = document.getElementById('error-indicator');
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

  function hideError() {
    errorIndicator.hidden = true;
    errorIndicator.textContent = '';
  }

  function showError(msg) {
    errorIndicator.textContent = msg;
    errorIndicator.hidden = false;
  }

  function validateDates() {
    var from = inputStart.value;
    var to = inputEnd.value;

    if (!from || !to) {
      showError('Preencha ambas as datas');
      return false;
    }

    if (from > to) {
      showError('Data inicial não pode ser posterior à data final');
      return false;
    }

    return true;
  }

  function updateDashboard() {
    if (!validateDates()) {
      indicator.hidden = true;
      return;
    }

    hideError();
    indicator.hidden = false;

    fetch('/dashboard/data?from=' + encodeURIComponent(inputStart.value) + '&to=' + encodeURIComponent(inputEnd.value), {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' }
    })
      .then(function (response) {
        if (!response.ok) {
          return response.json().then(function (data) {
            throw new Error(data.error || 'Erro ao atualizar dados');
          });
        }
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

        hideError();
        indicator.hidden = true;
      })
      .catch(function (error) {
        showError(error.message || 'Erro ao atualizar dados');
        console.error('Error updating dashboard:', error);
        indicator.hidden = true;
      });
  }

  inputStart.addEventListener('change', updateDashboard);
  inputEnd.addEventListener('change', updateDashboard);
  inputStart.addEventListener('blur', updateDashboard);
  inputEnd.addEventListener('blur', updateDashboard);
})();
