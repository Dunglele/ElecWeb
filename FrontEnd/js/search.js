/* Cytron Tech - Search Page Controller */

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('search-page-results')) return;

  const urlParams = new URLSearchParams(window.location.search);
  const query = (urlParams.get('q') || '').trim();

  document.getElementById('search-query-display').textContent = query ? `"${query}"` : 'Tất cả sản phẩm';
  if (document.getElementById('search-page-input')) {
    document.getElementById('search-page-input').value = query;
  }

  fetch(`${PATH_PREFIX}data/products.json`)
    .then(r => r.json())
    .then(products => {
      let matches = products;
      if (query) {
        const qLower = query.toLowerCase();
        matches = products.filter(p => 
          p.name.toLowerCase().includes(qLower) ||
          p.sku.toLowerCase().includes(qLower) ||
          p.brand.toLowerCase().includes(qLower) ||
          p.category_name.toLowerCase().includes(qLower)
        );
      }
      renderSearchResults(matches);
    })
    .catch(err => console.error("Error loading search products:", err));
});

function renderSearchResults(products) {
  const container = document.getElementById('search-page-results');
  const countSpan = document.getElementById('search-count-span');
  if (countSpan) countSpan.textContent = products.length;

  if (products.length === 0) {
    container.innerHTML = `
      <div class="col-12 text-center py-5 bg-white rounded border">
        <i class="fa-solid fa-magnifying-glass fs-1 text-muted mb-3"></i>
        <h5 class="fw-bold">Rất tiếc, không tìm thấy sản phẩm nào!</h5>
        <p class="text-muted">Thử kiểm tra lại từ khóa hoặc tìm kiếm sản phẩm khác như Raspberry Pi, Arduino...</p>
      </div>
    `;
    return;
  }

  container.innerHTML = products.map(p => `
    <div class="col-6 col-md-4 col-lg-3 mb-4">
      <div class="product-card">
        <a href="${PATH_PREFIX}pages/product-detail.html?id=${p.id}" class="product-img-wrap">
          <img src="${p.images[0]}" alt="${p.name}">
        </a>
        <div class="product-card-body">
          <div class="product-brand">${p.brand}</div>
          <h3 class="product-title">
            <a href="${PATH_PREFIX}pages/product-detail.html?id=${p.id}">${p.name}</a>
          </h3>
          <div class="current-price">${formatCurrency(p.price)}</div>
          <button class="btn btn-cytron-primary btn-add-cart-quick" onclick='quickAddToCart("${p.id}")'>
            <i class="fa-solid fa-cart-shopping me-1"></i> Thêm vào giỏ
          </button>
        </div>
      </div>
    </div>
  `).join('');
}
