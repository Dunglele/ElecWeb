/* Cytron Tech - Shopping Cart Engine (LocalStorage + VAT 8%) */

const CART_KEY = 'cytron_cart_items';

function getCart() {
  const data = localStorage.getItem(CART_KEY);
  return data ? JSON.parse(data) : [];
}

function saveCart(cart) {
  localStorage.setItem(CART_KEY, JSON.stringify(cart));
  updateCartBadge();
  renderMiniCart();
}

function addToCart(product, quantity = 1, variant = null) {
  let cart = getCart();
  const existingIndex = cart.findIndex(item => item.id === product.id && item.variant === variant);

  if (existingIndex > -1) {
    cart[existingIndex].quantity += parseInt(quantity);
  } else {
    cart.push({
      id: product.id,
      name: product.name,
      slug: product.slug,
      price: product.price,
      image: product.images ? product.images[0] : '',
      quantity: parseInt(quantity),
      variant: variant || ''
    });
  }

  saveCart(cart);
  showToast(`Đã thêm "${product.name}" vào giỏ hàng!`);
}

function updateCartQuantity(productId, variant, newQty) {
  let cart = getCart();
  const index = cart.findIndex(item => item.id === productId && item.variant === variant);
  
  if (index > -1) {
    if (newQty <= 0) {
      cart.splice(index, 1);
      showToast('Đã xóa sản phẩm khỏi giỏ hàng', 'info');
    } else {
      cart[index].quantity = parseInt(newQty);
    }
    saveCart(cart);
    if (typeof renderCartPage === 'function') renderCartPage();
  }
}

function removeFromCart(productId, variant) {
  let cart = getCart();
  cart = cart.filter(item => !(item.id === productId && item.variant === variant));
  saveCart(cart);
  showToast('Đã xóa sản phẩm khỏi giỏ hàng');
  if (typeof renderCartPage === 'function') renderCartPage();
}

function clearCart() {
  localStorage.removeItem(CART_KEY);
  updateCartBadge();
  renderMiniCart();
  if (typeof renderCartPage === 'function') renderCartPage();
}

function calculateCartTotals() {
  const cart = getCart();
  const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
  const shippingFee = subtotal > 1000000 || subtotal === 0 ? 0 : 30000;
  const vatTax = Math.round((subtotal + shippingFee) * 0.08); // 8% VAT tax
  const total = subtotal + shippingFee + vatTax;

  return { subtotal, shippingFee, vatTax, total, itemCount: cart.reduce((sum, i) => sum + i.quantity, 0) };
}

function updateCartBadge() {
  const totals = calculateCartTotals();
  const countBadge = document.getElementById('header-cart-count');
  const totalText = document.getElementById('header-cart-total');

  if (countBadge) countBadge.textContent = totals.itemCount;
  if (totalText) totalText.textContent = formatCurrency(totals.subtotal);
}

function renderMiniCart() {
  const container = document.getElementById('mini-cart-dropdown');
  if (!container) return;

  const cart = getCart();
  const totals = calculateCartTotals();

  if (cart.length === 0) {
    container.innerHTML = `
      <div class="text-center py-4">
        <i class="fa-solid fa-cart-shopping fs-1 text-muted mb-2"></i>
        <p class="mb-0 text-muted">Giỏ hàng của bạn đang trống</p>
      </div>
    `;
    return;
  }

  let itemsHtml = cart.map(item => `
    <div class="mini-cart-item">
      <img src="${item.image}" alt="${item.name}">
      <div class="flex-grow-1">
        <h6 class="mb-0 fs-13 text-truncate" style="max-width: 180px;">${item.name}</h6>
        ${item.variant ? `<small class="text-muted d-block">${item.variant}</small>` : ''}
        <small class="text-primary-cytron fw-bold">${formatCurrency(item.price)} × ${item.quantity}</small>
      </div>
      <button class="btn btn-sm text-danger p-0" onclick="removeFromCart('${item.id}', '${item.variant}')">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>
  `).join('');

  container.innerHTML = `
    <h6 class="fw-bold mb-3 pb-2 border-bottom">Giỏ Hàng (${totals.itemCount})</h6>
    <div style="max-height: 220px; overflow-y: auto;">
      ${itemsHtml}
    </div>
    <div class="border-top pt-2 mt-2">
      <div class="d-flex justify-content-between mb-2">
        <span>Tạm tính:</span>
        <strong class="text-primary-cytron">${formatCurrency(totals.subtotal)}</strong>
      </div>
      <div class="d-grid gap-2">
        <a href="${PATH_PREFIX}pages/cart.html" class="btn btn-cytron-primary btn-sm">Xem Giỏ Hàng & Thanh Toán</a>
      </div>
    </div>
  `;
}
