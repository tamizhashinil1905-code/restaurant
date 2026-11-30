(function () {
  const body = document.body;
  const sidebarToggle = document.getElementById('sidebarToggle');
  const backdrop = document.getElementById('sidebarBackdrop');

  function closeSidebar() {
    body.classList.remove('sidebar-open');
  }

  if (sidebarToggle) {
    sidebarToggle.addEventListener('click', function () {
      body.classList.toggle('sidebar-open');
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', closeSidebar);
  }

  document.querySelectorAll('.app-toast').forEach(function (toast) {
    setTimeout(function () {
      toast.classList.add('hide');
    }, 4200);
  });

  let pendingForm = null;
  const confirmModalEl = document.getElementById('confirmModal');
  const confirmText = document.getElementById('confirmText');
  const confirmYes = document.getElementById('confirmYes');
  const confirmModal = confirmModalEl && window.bootstrap
    ? window.bootstrap.Modal.getOrCreateInstance(confirmModalEl)
    : null;

  document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
      return;
    }
    const message = form.getAttribute('data-confirm');
    if (message && form.dataset.confirmed !== '1' && confirmModal) {
      event.preventDefault();
      pendingForm = form;
      confirmText.textContent = message;
      confirmModal.show();
      return;
    }
    const button = form.querySelector('[type="submit"]');
    if (button && !button.dataset.loading) {
      button.dataset.loading = '1';
      button.disabled = true;
    }
  });

  if (confirmYes) {
    confirmYes.addEventListener('click', function () {
      if (!pendingForm) {
        return;
      }
      pendingForm.dataset.confirmed = '1';
      confirmModal.hide();
      if (typeof pendingForm.requestSubmit === 'function') {
        pendingForm.requestSubmit();
      } else {
        pendingForm.submit();
      }
    });
  }

  const builder = document.getElementById('order-builder');
  if (builder) {
    const menu = JSON.parse(document.getElementById('menu-data').textContent || '[]');
    const oldCart = JSON.parse(document.getElementById('old-cart').textContent || '[]');
    const taxRate = Number(builder.dataset.tax || 0);
    const moneySymbol = builder.dataset.currency || '₹';
    const list = document.getElementById('menu-list');
    const search = document.getElementById('menu-search');
    const cartLines = document.getElementById('cart-lines');
    const cartInputs = document.getElementById('cart-inputs');
    const discountType = document.getElementById('discount-type');
    const discountValue = document.getElementById('discount-value');
    const cart = new Map();

    oldCart.forEach(function (row) {
      const id = String(row.menu_item_id || '');
      const item = menu.find(function (entry) { return String(entry.id) === id; });
      const qty = Number(row.qty || 0);
      if (item && qty > 0) {
        cart.set(id, qty);
      }
    });

    function currency(value) {
      return moneySymbol + value.toFixed(2);
    }

    function renderMenu() {
      const term = (search.value || '').toLowerCase();
      const groups = new Map();
      menu.forEach(function (item) {
        const haystack = (item.name + ' ' + item.category).toLowerCase();
        if (term && !haystack.includes(term)) {
          return;
        }
        if (!groups.has(item.category)) {
          groups.set(item.category, []);
        }
        groups.get(item.category).push(item);
      });
      list.innerHTML = '';
      if (groups.size === 0) {
        list.innerHTML = '<p class="muted">No dishes match that search.</p>';
        return;
      }
      groups.forEach(function (items, category) {
        const block = document.createElement('section');
        block.className = 'menu-group';
        const title = document.createElement('h3');
        title.textContent = category;
        block.appendChild(title);
        items.forEach(function (item) {
          const card = document.createElement('button');
          card.type = 'button';
          card.className = 'menu-pick';
          card.innerHTML = '<img alt="" hidden><span><strong></strong><small></small></span><em></em>';
          const photo = card.querySelector('img');
          if (item.image) {
            photo.src = item.image;
            photo.alt = item.name;
            photo.hidden = false;
          }
          card.querySelector('strong').textContent = item.name;
          card.querySelector('small').textContent = item.food_type === 'veg' ? 'Veg' : 'Non-veg';
          card.querySelector('em').textContent = currency(Number(item.price));
          card.addEventListener('click', function () {
            const key = String(item.id);
            cart.set(key, Math.min(50, (cart.get(key) || 0) + 1));
            renderCart();
          });
          block.appendChild(card);
        });
        list.appendChild(block);
      });
    }

    function renderCart() {
      cartLines.innerHTML = '';
      cartInputs.innerHTML = '';
      let subtotal = 0;
      let index = 0;
      cart.forEach(function (qty, id) {
        const item = menu.find(function (entry) { return String(entry.id) === id; });
        if (!item) {
          return;
        }
        const line = Number(item.price) * qty;
        subtotal += line;
        const row = document.createElement('div');
        row.className = 'cart-row';
        row.innerHTML = '<img alt="" hidden><div><strong></strong><small></small></div><div class="qty-ctrl"><button type="button" data-dir="-1">−</button><span></span><button type="button" data-dir="1">+</button></div><b></b>';
        const linePhoto = row.querySelector('img');
        if (item.image) {
          linePhoto.src = item.image;
          linePhoto.alt = item.name;
          linePhoto.hidden = false;
        }
        row.querySelector('strong').textContent = item.name;
        row.querySelector('small').textContent = currency(Number(item.price));
        row.querySelector('.qty-ctrl span').textContent = String(qty);
        row.querySelector('b').textContent = currency(line);
        row.querySelectorAll('button').forEach(function (button) {
          button.addEventListener('click', function () {
            const next = qty + Number(button.dataset.dir);
            if (next <= 0) {
              cart.delete(id);
            } else {
              cart.set(id, Math.min(50, next));
            }
            renderCart();
          });
        });
        cartLines.appendChild(row);
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'items[' + index + '][menu_item_id]';
        idInput.value = id;
        const qtyInput = document.createElement('input');
        qtyInput.type = 'hidden';
        qtyInput.name = 'items[' + index + '][qty]';
        qtyInput.value = String(qty);
        cartInputs.appendChild(idInput);
        cartInputs.appendChild(qtyInput);
        index += 1;
      });
      if (index === 0) {
        cartLines.innerHTML = '<p class="muted">Select dishes to start an order.</p>';
      }
      const type = discountType.value;
      const rawDiscount = Math.max(0, Number(discountValue.value || 0));
      let discount = 0;
      if (type === 'percent') {
        discount = subtotal * (Math.min(100, rawDiscount) / 100);
      } else if (type === 'fixed') {
        discount = Math.min(subtotal, rawDiscount);
      }
      const taxable = Math.max(0, subtotal - discount);
      const tax = taxable * (taxRate / 100);
      document.getElementById('sum-subtotal').textContent = currency(subtotal);
      document.getElementById('sum-discount').textContent = currency(discount);
      document.getElementById('sum-tax').textContent = currency(tax);
      document.getElementById('sum-total').textContent = currency(taxable + tax);
    }

    search.addEventListener('input', renderMenu);
    discountType.addEventListener('change', renderCart);
    discountValue.addEventListener('input', renderCart);
    renderMenu();
    renderCart();
  }

  const refreshSeconds = Number(body.dataset.autorefresh || 0);
  const refreshLabel = document.getElementById('refreshLabel');
  if (refreshSeconds > 0 && refreshLabel) {
    let remaining = refreshSeconds;
    let paused = false;
    const toggle = document.getElementById('refreshToggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        paused = !paused;
        toggle.textContent = paused ? 'Resume refresh' : 'Pause refresh';
      });
    }
    setInterval(function () {
      if (paused) {
        refreshLabel.textContent = 'Refresh paused';
        return;
      }
      remaining -= 1;
      if (remaining <= 0) {
        window.location.reload();
        return;
      }
      refreshLabel.textContent = 'Refreshing in ' + remaining + 's';
    }, 1000);
  }

  const dishPhoto = document.getElementById('dish-photo');
  const photoPreview = document.getElementById('photo-preview');
  if (dishPhoto && photoPreview) {
    dishPhoto.addEventListener('change', function () {
      const file = dishPhoto.files && dishPhoto.files[0];
      if (!file) {
        return;
      }
      photoPreview.src = URL.createObjectURL(file);
      photoPreview.hidden = false;
      photoPreview.alt = 'Selected dish photo';
    });
  }

  const chartCanvas = document.getElementById('salesChart');
  if (chartCanvas && window.Chart) {
    const payload = JSON.parse(chartCanvas.dataset.chart || '{"labels":[],"values":[]}');
    new window.Chart(chartCanvas, {
      type: 'line',
      data: {
        labels: payload.labels,
        datasets: [{
          label: 'Revenue',
          data: payload.values,
          borderColor: '#8c3a3a',
          backgroundColor: 'rgba(140, 58, 58, 0.12)',
          fill: true,
          tension: 0.35,
          pointRadius: 3,
          pointBackgroundColor: '#241816'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true, ticks: { precision: 0 } }
        }
      }
    });
  }
})();
