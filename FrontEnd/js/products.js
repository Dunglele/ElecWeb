/* Cytron Tech - Product Catalog Listing & Filtering */

let allCatalogProducts = [];
let currentCategory = null;
let currentBrand = null;
let currentSort = 'default';
let isListView = false;

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('product-catalog-grid')) return;

  const urlParams = new URLSearchParams(window.location.search);
  currentCategory = urlParams.get('category');
  currentBrand = urlParams.get('brand');

  Promise.all([
    fetch(`${PATH_PREFIX}data/products.json`).then(r => r.json()),
    fetch(`${PATH_PREFIX}data/categories.json`).then(r => r.json())
  ]).then(([products, categories]) => {
    allCatalogProducts = products;
    renderSidebarCategories(categories);
    applyCatalogFilters();
  }).catch(err => console.error("Error loading products catalog:", err));

  setupCatalogEventListeners();
});

function renderSidebarCategories(categories) {
  const container = document.getElementById('sidebar-category-list');
  if (!container) return;

  container.innerHTML = categories.map(cat => `
    <div class="mb-2">
      <a href="${PATH_PREFIX}pages/products.html?category=${cat.slug}" class="fw-bold d-block mb-1 text-dark">
        <i class="${cat.icon} me-1 text-primary-cytron"></i> ${cat.name}
      </a>
      <div class="ps-3 border-start">
        ${cat.subcategories.map(sub => `
          <div class="form-check mb-1">
            <input class="form-check-input cat-checkbox" type="checkbox" value="${sub.slug}" id="cat-${sub.id}" ${currentCategory === sub.slug ? 'checked' : ''}>
            <label class="form-check-label fs-13 text-muted" for="cat-${sub.id}">
              ${sub.name} <span class="badge bg-light text-dark">(${sub.count})</span>
            </label>
          </div>
        `).join('')}
      </div>
    </div>
  `).join('');
}

function applyCatalogFilters() {
  let filtered = [...allCatalogProducts];

  // Category filter
  if (currentCategory) {
    filtered = filtered.filter(p => p.category_slug === currentCategory || p.category_slug.includes(currentCategory));
  }

  // Checked sidebar category checkboxes
  const checkedCats = Array.from(document.querySelectorAll('.cat-checkbox:checked')).map(cb => cb.value);
  if (checkedCats.length > 0) {
    filtered = filtered.filter(p => checkedCats.includes(p.category_slug));
  }

  // Price Range Filter
  const minPriceInput = document.getElementById('filter-min-price');
  const maxPriceInput = document.getElementById('filter-max-price');
  if (minPriceInput && minPriceInput.value) {
    filtered = filtered.filter(p => p.price >= parseInt(minPriceInput.value));
  }
  if (maxPriceInput && maxPriceInput.value) {
    filtered = filtered.filter(p => p.price <= parseInt(maxPriceInput.value));
  }

  // Sort
  if (currentSort === 'price-asc') {
    filtered.sort((a, b) => a.price - b.price);
  } else if (currentSort === 'price-desc') {
    filtered.sort((a, b) => b.price - a.price);
  } else if (currentSort === 'rating') {
    filtered.sort((a, b) => b.rating - a.rating);
  } else if (currentSort === 'discount') {
    filtered.sort((a, b) => b.discount - a.discount);
  }

  renderCatalogGrid(filtered);
}

function renderCatalogGrid(products) {
  const container = document.getElementById('product-catalog-grid');
  const countBadge = document.getElementById('catalog-count-badge');
  if (!container) return;

  if (countBadge) countBadge.textContent = `${products.length} sản phẩm`;

  if (products.length === 0) {
    container.innerHTML = `
      <div class="col-12 text-center py-5 bg-white rounded">
        <i class="fa-solid fa-box-open fs-1 text-muted mb-3"></i>
        <h5 class="fw-bold">Không tìm thấy sản phẩm nào!</h5>
        <p class="text-muted">Vui lòng thử điều chỉnh lại bộ lọc giá hoặc danh mục.</p>
        <button class="btn btn-cytron-outline mt-2" onclick="resetCatalogFilters()">Xóa tất cả bộ lọc</button>
      </div>
    `;
    return;
  }

  const colClass = isListView ? 'col-12' : 'col-6 col-md-4 col-lg-3';

  container.innerHTML = products.map(p => `
    <div class="${colClass} mb-4">
      <div class="product-card">
        <div class="product-card-badge">
          ${p.discount > 0 ? `<span class="badge-discount">-${p.discount}%</span>` : ''}
          ${p.hot ? `<span class="badge-hot">HOT</span>` : ''}
        </div>
        <a href="${PATH_PREFIX}pages/product-detail.html?id=${p.id}" class="product-img-wrap">
          <img src="${p.images[0]}" alt="${p.name}">
        </a>
        <div class="product-card-body">
          <div class="product-brand">${p.brand}</div>
          <h3 class="product-title">
            <a href="${PATH_PREFIX}pages/product-detail.html?id=${p.id}">${p.name}</a>
          </h3>
          <div class="product-rating">
            ${'<i class="fa-solid fa-star"></i>'.repeat(Math.floor(p.rating))}
            <span>(${p.reviews_count})</span>
          </div>
          <div class="product-price-wrap">
            <span class="current-price">${formatCurrency(p.price)}</span>
            ${p.old_price ? `<span class="old-price">${formatCurrency(p.old_price)}</span>` : ''}
          </div>
          <button class="btn btn-cytron-primary btn-add-cart-quick" onclick='quickAddToCart("${p.id}")'>
            <i class="fa-solid fa-cart-shopping me-1"></i> Thêm vào giỏ
          </button>
        </div>
      </div>
    </div>
  `).join('');
}

function quickAddToCart(productId) {
  const product = allCatalogProducts.find(p => p.id === productId);
  if (product) {
    addToCart(product, 1);
  }
}

function setupCatalogEventListeners() {
  document.addEventListener('change', (e) => {
    if (e.target.classList.contains('cat-checkbox')) {
      applyCatalogFilters();
    }
  });

  const sortSelect = document.getElementById('catalog-sort-select');
  if (sortSelect) {
    sortSelect.addEventListener('change', (e) => {
      currentSort = e.target.value;
      applyCatalogFilters();
    });
  }

  const filterBtn = document.getElementById('btn-apply-price-filter');
  if (filterBtn) {
    filterBtn.addEventListener('click', () => applyCatalogFilters());
  }

  const gridViewBtn = document.getElementById('btn-view-grid');
  const listViewBtn = document.getElementById('btn-view-list');
  if (gridViewBtn && listViewBtn) {
    gridViewBtn.addEventListener('click', () => {
      isListView = false;
      gridViewBtn.classList.add('active');
      listViewBtn.classList.remove('active');
      applyCatalogFilters();
    });
    listViewBtn.addEventListener('click', () => {
      isListView = true;
      listViewBtn.classList.add('active');
      gridViewBtn.classList.remove('active');
      applyCatalogFilters();
    });
  }
}

function resetCatalogFilters() {
  document.querySelectorAll('.cat-checkbox').forEach(cb => cb.checked = false);
  const minPriceInput = document.getElementById('filter-min-price');
  const maxPriceInput = document.getElementById('filter-max-price');
  if (minPriceInput) minPriceInput.value = '';
  if (maxPriceInput) maxPriceInput.value = '';
  currentCategory = null;
  applyCatalogFilters();
}
