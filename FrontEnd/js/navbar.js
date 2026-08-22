/* Cytron Tech - Navbar & Live Search Interactivity */

document.addEventListener('DOMContentLoaded', () => {
  setupLiveSearch();
  setupMiniCartToggle();
});

function setupLiveSearch() {
  const searchInput = document.getElementById('header-search-input');
  const resultsDropdown = document.getElementById('search-results-popover');
  if (!searchInput || !resultsDropdown) return;

  let allProducts = [];
  fetch(`${PATH_PREFIX}data/products.json`)
    .then(res => res.json())
    .then(data => { allProducts = data; })
    .catch(err => console.error("Error loading search products data:", err));

  searchInput.addEventListener('input', (e) => {
    const query = e.target.value.trim().toLowerCase();
    if (query.length < 2) {
      resultsDropdown.classList.remove('show');
      return;
    }

    const matches = allProducts.filter(p => 
      p.name.toLowerCase().includes(query) || 
      p.sku.toLowerCase().includes(query) ||
      p.brand.toLowerCase().includes(query)
    ).slice(0, 5);

    if (matches.length === 0) {
      resultsDropdown.innerHTML = `<div class="p-3 text-muted text-center">Không tìm thấy sản phẩm phù hợp "${query}"</div>`;
    } else {
      resultsDropdown.innerHTML = matches.map(p => `
        <a href="${PATH_PREFIX}pages/product-detail.html?id=${p.id}" class="search-item text-decoration-none">
          <img src="${p.images[0]}" alt="${p.name}">
          <div>
            <div class="fw-bold fs-13 text-dark">${p.name}</div>
            <div class="text-primary-cytron fw-bold fs-12">${formatCurrency(p.price)}</div>
          </div>
        </a>
      `).join('') + `
        <a href="${PATH_PREFIX}pages/search.html?q=${encodeURIComponent(query)}" class="d-block p-2 text-center text-primary-cytron fw-bold border-top fs-12">
          Xem tất cả kết quả cho "${query}"
        </a>
      `;
    }
    resultsDropdown.classList.add('show');
  });

  document.addEventListener('click', (e) => {
    if (!searchInput.contains(e.target) && !resultsDropdown.contains(e.target)) {
      resultsDropdown.classList.remove('show');
    }
  });
}

function setupMiniCartToggle() {
  const toggleBtn = document.getElementById('mini-cart-toggle');
  const dropdown = document.getElementById('mini-cart-dropdown');
  if (!toggleBtn || !dropdown) return;

  toggleBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    renderMiniCart();
    dropdown.classList.toggle('show');
  });

  document.addEventListener('click', (e) => {
    if (!dropdown.contains(e.target) && !toggleBtn.contains(e.target)) {
      dropdown.classList.remove('show');
    }
  });
}
