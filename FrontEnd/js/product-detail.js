/* Cytron Tech - Product Detail Page Interactivity */

let currentProduct = null;
let selectedVariant = null;

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('product-detail-container')) return;

  const urlParams = new URLSearchParams(window.location.search);
  const productId = urlParams.get('id') || 'p-rpi5-8gb';

  fetch(`${PATH_PREFIX}data/products.json`)
    .then(r => r.json())
    .then(products => {
      currentProduct = products.find(p => p.id === productId) || products[0];
      renderProductDetail(currentProduct);
      renderRelatedProducts(products, currentProduct);
    })
    .catch(err => console.error("Error loading product detail:", err));
});

function renderProductDetail(product) {
  const container = document.getElementById('product-detail-container');
  if (!container) return;

  // Set selected variant default
  if (product.variants && product.variants.length > 0) {
    selectedVariant = `${product.variants[0].name}: ${product.variants[0].options[0]}`;
  }

  container.innerHTML = `
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-4">
      <ol class="breadcrumb fs-13">
        <li class="breadcrumb-item"><a href="${PATH_PREFIX}index.html">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="${PATH_PREFIX}pages/products.html">Sản phẩm</a></li>
        <li class="breadcrumb-item"><a href="${PATH_PREFIX}pages/products.html?category=${product.category_slug}">${product.category_name}</a></li>
        <li class="breadcrumb-item active" aria-current="page">${product.name}</li>
      </ol>
    </nav>

    <div class="row g-4">
      <!-- Product Gallery Left -->
      <div class="col-lg-5">
        <img src="${product.images[0]}" alt="${product.name}" id="main-gallery-image" class="main-product-img">
        <div class="thumbnail-list">
          ${product.images.map((img, idx) => `
            <img src="${img}" alt="Thumbnail ${idx + 1}" class="thumb-item ${idx === 0 ? 'active' : ''}" onclick="switchDetailImage(this, '${img}')">
          `).join('')}
        </div>
      </div>

      <!-- Product Details Right -->
      <div class="col-lg-7">
        <span class="badge bg-secondary mb-2">${product.brand}</span>
        <h1 class="h3 fw-bold text-dark mb-2">${product.name}</h1>
        <div class="d-flex align-items-center gap-3 mb-3 fs-13 text-muted">
          <span>Mã SKU: <strong class="text-dark">${product.sku}</strong></span>
          <span>|</span>
          <span class="text-warning"><i class="fa-solid fa-star"></i> ${product.rating} (${product.reviews_count} đánh giá)</span>
          <span>|</span>
          <span class="text-success fw-bold"><i class="fa-solid fa-circle-check me-1"></i> Còn ${product.stock} sản phẩm</span>
        </div>

        <div class="p-3 bg-light rounded mb-4 border d-flex align-items-baseline gap-3">
          <span class="h2 fw-bold text-primary-cytron mb-0">${formatCurrency(product.price)}</span>
          ${product.old_price ? `<span class="fs-5 text-muted text-decoration-line-through">${formatCurrency(product.old_price)}</span>` : ''}
          ${product.discount > 0 ? `<span class="badge bg-danger">Tiết kiệm ${product.discount}%</span>` : ''}
        </div>

        <!-- Variants Picker -->
        ${product.variants && product.variants.length > 0 ? `
          <div class="mb-4">
            <label class="fw-bold mb-2 fs-14">${product.variants[0].name}:</label>
            <div class="d-flex gap-2">
              ${product.variants[0].options.map((opt, idx) => `
                <button type="button" class="btn ${idx === 0 ? 'btn-cytron-primary' : 'btn-outline-secondary'} variant-opt-btn" onclick="selectVariantOption(this, '${product.variants[0].name}: ${opt}')">
                  ${opt}
                </button>
              `).join('')}
            </div>
          </div>
        ` : ''}

        <!-- Quantity Counter & Buttons -->
        <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
          <label class="fw-bold fs-14 me-2">Số lượng:</label>
          <div class="input-group" style="width: 130px;">
            <button class="btn btn-outline-secondary" type="button" onclick="adjustDetailQty(-1)">-</button>
            <input type="number" id="detail-qty-input" class="form-control text-center" value="1" min="1" max="${product.stock}">
            <button class="btn btn-outline-secondary" type="button" onclick="adjustDetailQty(1)">+</button>
          </div>

          <button class="btn btn-cytron-primary px-4 py-2 fw-bold" onclick="addCurrentProductToCart(false)">
            <i class="fa-solid fa-cart-shopping me-2"></i> THÊM VÀO GIỎ HÀNG
          </button>
          <button class="btn btn-dark px-4 py-2 fw-bold" onclick="addCurrentProductToCart(true)">
            MUA NGAY
          </button>
        </div>

        <!-- Highlights list -->
        <div class="border-top pt-3 fs-13 text-secondary">
          <p class="mb-1"><i class="fa-solid fa-truck-fast text-primary-cytron me-2"></i> Giao hàng hỏa tốc trong 2H tại TP.HCM</p>
          <p class="mb-1"><i class="fa-solid fa-rotate-left text-primary-cytron me-2"></i> Đổi mới 1:1 trong 7 ngày nếu lỗi từ nhà sản xuất</p>
          <p class="mb-0"><i class="fa-solid fa-shield-halved text-primary-cytron me-2"></i> Bảo hành chính hãng 12 tháng tại Cytron Vietnam</p>
        </div>
      </div>
    </div>

    <!-- Technical Specs & Description Tabs -->
    <div class="mt-5">
      <ul class="nav nav-tabs fw-bold" id="productTab" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active text-dark" id="specs-tab" data-bs-toggle="tab" data-bs-target="#specs-pane" type="button" role="tab">Thông Số Kỹ Thuật</button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link text-dark" id="desc-tab" data-bs-toggle="tab" data-bs-target="#desc-pane" type="button" role="tab">Mô Tả Chi Tiết</button>
        </li>
      </ul>
      <div class="tab-content bg-white p-4 border border-top-0 rounded-bottom" id="productTabContent">
        <div class="tab-pane fade show active" id="specs-pane" role="tabpanel">
          <table class="table table-striped table-bordered fs-13 mb-0">
            <tbody>
              ${Object.entries(product.specs || {}).map(([key, val]) => `
                <tr>
                  <th style="width: 250px;" class="bg-light">${key}</th>
                  <td>${val}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
        <div class="tab-pane fade" id="desc-pane" role="tabpanel">
          <p class="lh-lg fs-14 text-dark">${product.description}</p>
        </div>
      </div>
    </div>
  `;
}

function switchDetailImage(el, imgSrc) {
  document.querySelectorAll('.thumb-item').forEach(img => img.classList.remove('active'));
  el.classList.add('active');
  document.getElementById('main-gallery-image').src = imgSrc;
}

function selectVariantOption(btnEl, variantStr) {
  document.querySelectorAll('.variant-opt-btn').forEach(btn => {
    btn.classList.remove('btn-cytron-primary');
    btn.classList.add('btn-outline-secondary');
  });
  btnEl.classList.remove('btn-outline-secondary');
  btnEl.classList.add('btn-cytron-primary');
  selectedVariant = variantStr;
}

function adjustDetailQty(amount) {
  const input = document.getElementById('detail-qty-input');
  if (!input) return;
  let newQty = parseInt(input.value) + amount;
  if (newQty < 1) newQty = 1;
  input.value = newQty;
}

function addCurrentProductToCart(isBuyNow = false) {
  if (!currentProduct) return;
  const qty = parseInt(document.getElementById('detail-qty-input').value) || 1;
  addToCart(currentProduct, qty, selectedVariant);
  if (isBuyNow) {
    window.location.href = `${PATH_PREFIX}pages/cart.html`;
  }
}

function renderRelatedProducts(allProducts, product) {
  const container = document.getElementById('related-products-grid');
  if (!container) return;

  const related = allProducts.filter(p => p.id !== product.id).slice(0, 4);
  container.innerHTML = related.map(p => `
    <div class="col-6 col-md-3">
      <div class="product-card">
        <a href="${PATH_PREFIX}pages/product-detail.html?id=${p.id}" class="product-img-wrap">
          <img src="${p.images[0]}" alt="${p.name}">
        </a>
        <div class="product-card-body">
          <h4 class="product-title"><a href="${PATH_PREFIX}pages/product-detail.html?id=${p.id}">${p.name}</a></h4>
          <div class="current-price text-primary-cytron fw-bold">${formatCurrency(p.price)}</div>
        </div>
      </div>
    </div>
  `).join('');
}
