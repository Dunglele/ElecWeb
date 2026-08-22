/* Cytron Tech - Main JavaScript Core */

const PATH_PREFIX = window.location.pathname.includes('/pages/') ? '../' : './';

// Currency Formatter Utility
function formatCurrency(amount) {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' })
    .format(amount)
    .replace('₫', 'đ');
}

// Global Toast Alert Notification System
function showToast(message, type = 'success') {
  let container = document.querySelector('.toast-container-custom');
  if (!container) {
    container = document.createElement('div');
    container.className = 'toast-container-custom';
    document.body.appendChild(container);
  }

  const iconClass = type === 'success' ? 'fa-check-circle text-success' : 'fa-info-circle text-warning';
  const toast = document.createElement('div');
  toast.className = 'toast-custom';
  toast.innerHTML = `<i class="fa-solid ${iconClass} fs-5"></i> <span>${message}</span>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transition = 'opacity 0.3s ease';
    setTimeout(() => toast.remove(), 300);
  }, 3000);
}

// Inject Shared Header & Footer Components
document.addEventListener('DOMContentLoaded', () => {
  renderHeader();
  renderFooter();
  updateCartBadge();
});

function renderHeader() {
  const headerContainer = document.getElementById('global-header');
  if (!headerContainer) return;

  headerContainer.innerHTML = `
    <!-- Top Bar -->
    <div class="top-bar">
      <div class="container d-flex justify-content-between align-items-center">
        <div class="d-flex gap-3 align-items-center">
          <span><i class="fa-solid fa-phone text-primary-cytron me-1"></i> Hotline: 0987.654.321 (HCM)</span>
          <span class="d-none d-md-inline">|</span>
          <span class="d-none d-md-inline"><i class="fa-solid fa-envelope me-1"></i> support@cytrontech.vn</span>
        </div>
        <div class="d-flex gap-3 align-items-center">
          <a href="${PATH_PREFIX}pages/blog.html"><i class="fa-solid fa-newspaper me-1"></i> Dự án & Bài viết</a>
          <a href="${PATH_PREFIX}pages/policy.html"><i class="fa-solid fa-shield-halved me-1"></i> Bảo hành & Đổi trả</a>
          <a href="${PATH_PREFIX}pages/login.html"><i class="fa-solid fa-user me-1"></i> Đăng nhập / Đăng ký</a>
        </div>
      </div>
    </div>

    <!-- Main Header -->
    <div class="main-header">
      <div class="container">
        <div class="row align-items-center">
          <div class="col-6 col-lg-3 d-flex align-items-center gap-2">
            <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNav">
              <i class="fa-solid fa-bars"></i>
            </button>
            <a href="${PATH_PREFIX}index.html">
              <img src="https://static.cytron.io/image/catalog/logo/cytron-marketplace-200x100.png" alt="Cytron Việt Nam Logo" class="brand-logo">
            </a>
          </div>
          
          <div class="col-12 col-lg-6 mt-2 mt-lg-0">
            <div class="search-box-wrap me-lg-3">
              <form action="${PATH_PREFIX}pages/search.html" method="GET" class="input-group">
                <input type="text" name="q" id="header-search-input" class="form-control" placeholder="Nhập tên sản phẩm, ví dụ: Raspberry Pi 5, Arduino, ESP32..." autocomplete="off">
                <button class="btn btn-search" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
              </form>
              <div id="search-results-popover" class="search-results-dropdown"></div>
            </div>
          </div>

          <div class="col-6 col-lg-3 d-flex justify-content-end align-items-center gap-3 mt-2 mt-lg-0">
            <a href="${PATH_PREFIX}pages/account.html" class="header-action-btn d-none d-md-flex">
              <i class="fa-regular fa-user"></i>
              <div class="lh-1">
                <small class="text-muted d-block" style="font-size: 10px;">Tài khoản</small>
                <strong style="font-size: 12px;">Đăng nhập</strong>
              </div>
            </a>
            
            <div class="position-relative">
              <div class="header-action-btn" id="mini-cart-toggle">
                <i class="fa-solid fa-cart-shopping position-relative"></i>
                <span class="cart-badge" id="header-cart-count">0</span>
                <div class="lh-1 d-none d-md-block">
                  <small class="text-muted d-block" style="font-size: 10px;">Giỏ hàng</small>
                  <strong style="font-size: 12px;" id="header-cart-total">0đ</strong>
                </div>
              </div>
              <div id="mini-cart-dropdown" class="mini-cart-dropdown"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Navigation Bar -->
    <div class="main-nav-bar d-none d-lg-block">
      <div class="container">
        <ul class="nav">
          <li class="nav-item">
            <a class="nav-link nav-link-custom cat-btn-dropdown" href="${PATH_PREFIX}pages/products.html">
              <i class="fa-solid fa-list me-1"></i> Tất cả danh mục
            </a>
          </li>
          <li class="nav-item"><a class="nav-link nav-link-custom" href="${PATH_PREFIX}index.html">Trang chủ</a></li>
          <li class="nav-item"><a class="nav-link nav-link-custom" href="${PATH_PREFIX}pages/products.html?category=raspberry-pi"><i class="fa-brands fa-raspberry-pi text-danger"></i> Raspberry Pi</a></li>
          <li class="nav-item"><a class="nav-link nav-link-custom" href="${PATH_PREFIX}pages/products.html?category=arduino">Arduino</a></li>
          <li class="nav-item"><a class="nav-link nav-link-custom" href="${PATH_PREFIX}pages/products.html?category=nvidia-jetson">NVIDIA Jetson</a></li>
          <li class="nav-item"><a class="nav-link nav-link-custom" href="${PATH_PREFIX}pages/products.html?category=iot-wireless">IoT & Wireless</a></li>
          <li class="nav-item"><a class="nav-link nav-link-custom" href="${PATH_PREFIX}pages/blog.html">Dự án STEM</a></li>
        </ul>
      </div>
    </div>

    <!-- Mobile Offcanvas Nav -->
    <div class="offcanvas offcanvas-start mobile-offcanvas-nav" tabindex="-1" id="mobileNav">
      <div class="offcanvas-header border-bottom">
        <img src="https://static.cytron.io/image/catalog/logo/cytron-marketplace-200x100.png" alt="Cytron Logo" style="height: 36px;">
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
      </div>
      <div class="offcanvas-body p-0">
        <div class="list-group list-group-flush">
          <a href="${PATH_PREFIX}index.html" class="mobile-nav-link">Trang chủ</a>
          <a href="${PATH_PREFIX}pages/products.html" class="mobile-nav-link">Tất cả sản phẩm</a>
          <a href="${PATH_PREFIX}pages/products.html?category=raspberry-pi" class="mobile-nav-link">Raspberry Pi</a>
          <a href="${PATH_PREFIX}pages/products.html?category=arduino" class="mobile-nav-link">Arduino</a>
          <a href="${PATH_PREFIX}pages/products.html?category=nvidia-jetson" class="mobile-nav-link">NVIDIA Jetson</a>
          <a href="${PATH_PREFIX}pages/cart.html" class="mobile-nav-link">Giỏ hàng</a>
          <a href="${PATH_PREFIX}pages/login.html" class="mobile-nav-link">Đăng nhập / Đăng ký</a>
        </div>
      </div>
    </div>
  `;
}

function renderFooter() {
  const footerContainer = document.getElementById('global-footer');
  if (!footerContainer) return;

  footerContainer.innerHTML = `
    <footer class="main-footer">
      <div class="container">
        <div class="row g-4">
          <div class="col-lg-4 col-md-6">
            <h5>CÔNG TY TNHH CYTRON TECHNOLOGIES VIỆT NAM</h5>
            <p style="font-size: 13px; color: #bbb;" class="lh-base">
              Nhà phân phối ủy quyền chính thức của Raspberry Pi Foundation, Arduino, NVIDIA và các thương hiệu linh kiện điện tử STEM hàng đầu tại Việt Nam.
            </p>
            <p class="mb-1"><i class="fa-solid fa-location-dot text-primary-cytron me-2"></i> Số 12 Đường Số 4, KDC Cityland Park Hills, P.10, Q.Gò Vấp, TP.HCM</p>
            <p class="mb-1"><i class="fa-solid fa-phone text-primary-cytron me-2"></i> (028) 38 123 456 - 0987 654 321</p>
            <p><i class="fa-solid fa-envelope text-primary-cytron me-2"></i> vietnam@cytron.io</p>
          </div>

          <div class="col-lg-2 col-md-6">
            <h5>VỀ CYTRON</h5>
            <ul class="footer-links">
              <li><a href="${PATH_PREFIX}pages/policy.html">Giới thiệu công ty</a></li>
              <li><a href="${PATH_PREFIX}pages/blog.html">Dự án & Hướng dẫn</a></li>
              <li><a href="${PATH_PREFIX}pages/policy.html">Chính sách bảo mật</a></li>
              <li><a href="${PATH_PREFIX}pages/policy.html">Điều khoản sử dụng</a></li>
              <li><a href="${PATH_PREFIX}pages/policy.html">Tuyển dụng</a></li>
            </ul>
          </div>

          <div class="col-lg-3 col-md-6">
            <h5>HỖ TRỢ KHÁCH HÀNG</h5>
            <ul class="footer-links">
              <li><a href="${PATH_PREFIX}pages/policy.html">Chính sách bảo hành</a></li>
              <li><a href="${PATH_PREFIX}pages/policy.html">Hướng dẫn mua hàng & Thanh toán</a></li>
              <li><a href="${PATH_PREFIX}pages/policy.html">Chính sách vận chuyển toàn quốc</a></li>
              <li><a href="${PATH_PREFIX}pages/policy.html">Quy định đổi trả hàng</a></li>
              <li><a href="${PATH_PREFIX}pages/cart.html">Kiểm tra đơn hàng</a></li>
            </ul>
          </div>

          <div class="col-lg-3 col-md-6">
            <h5>ĐĂNG KÝ NHẬN TIN</h5>
            <p style="font-size: 12px; color: #bbb;">Nhận mã giảm giá 50.000đ và tin tức sản phẩm mới nhất từ Cytron.</p>
            <form class="mb-3" onsubmit="event.preventDefault(); showToast('Đăng ký nhận bản tin thành công!');">
              <div class="input-group">
                <input type="email" class="form-control form-control-sm" placeholder="Email của bạn..." required>
                <button class="btn btn-cytron-primary btn-sm" type="submit">Gửi</button>
              </div>
            </form>
            <div>
              <p class="mb-2" style="font-size: 12px; font-weight: bold;">ĐÃ THÔNG BÁO BỘ CÔNG THƯƠNG</p>
              <img src="https://static.cytron.io/image/catalog/Banner/logoSaleNoti.png" alt="Bộ Công Thương Badge" class="bo-cong-thuong-badge">
            </div>
          </div>
        </div>

        <div class="footer-bottom d-flex flex-column flex-md-row justify-content-between align-items-center">
          <p class="mb-0">© 2026 Cytron Technologies Vietnam. All rights reserved. Reverse engineered & cloned for demonstration.</p>
          <div class="d-flex gap-3 fs-5 mt-2 mt-md-0">
            <a href="#" class="text-white"><i class="fa-brands fa-facebook"></i></a>
            <a href="#" class="text-white"><i class="fa-brands fa-youtube"></i></a>
            <a href="#" class="text-white"><i class="fa-brands fa-github"></i></a>
          </div>
        </div>
      </div>
    </footer>
  `;
}

// Back to Top Button
document.addEventListener('DOMContentLoaded', () => {
  const btnBackToTop = document.getElementById('btnBackToTop');
  if (!btnBackToTop) return;

  window.addEventListener('scroll', () => {
    if (window.scrollY > 300) {
      btnBackToTop.classList.add('show');
    } else {
      btnBackToTop.classList.remove('show');
    }
  });

  btnBackToTop.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
});