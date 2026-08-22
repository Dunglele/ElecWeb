# Testing Checklist

- [x] 1. Verify Homepage (index.html)
    - [x] Header top bar, main logo, search input, header navigation. (Verified top bar, logo, and nav links. Custom mock fetch simulates backend data).
    - [x] Hero slider carousel and banners. (Layout verified).
    - [x] Coupon discount cards. (Verified, discount copies to clipboard).
    - [x] Featured products grid rendering. (Verified layout and cards).
    - [x] Brands logos & blog post preview cards. (Verified structure).
    - [x] Footer section. (Verified layout and links).
- [x] 2. Test Navbar Links & Page Navigation (products.html)
    - [x] Navigate to products page.
    - [x] Verify product catalog grid.
    - [x] Verify category sidebar checkboxes.
    - [x] Verify price filter inputs.
    - [x] Verify sorting dropdown.
    - [x] Verify grid/list view toggle.
- [x] 3. Test Product Detail Page (product-detail.html)
    - [x] Navigate to a product detail page (e.g., Raspberry Pi 5 8GB). (Successfully loaded with mock fetch).
    - [x] Verify thumbnail image switcher. (Works, active classes and main image update correctly).
    - [x] Verify RAM size variant picker buttons. (Works, updates button class when clicked).
    - [x] Verify quantity increment/decrement (+/-) buttons. (Works, quantity updates dynamically).
    - [x] Test "THÊM VÀO GIỎ HÀNG" button (toast notification & cart badge). (Works, cart count and price update in header, toast displays).
- [x] 4. Test Cart Page (cart.html)
    - [x] Navigate to cart page (via "MUA NGAY" or header cart). (Works).
    - [x] Verify cart table rendering with correct details (product name, quantity, subtotal, VAT, grand total). (Works, calculations are correct).
    - [x] Verify cart quantity controls (+/- buttons) and dynamic recalculation. (Works).
    - [x] Verify coupon code input and application ("CYTRON50K" for 50k discount). (Works, total correctly decrements by 50,000).
    - [x] Proceed to checkout button. (Works).
- [x] 5. Test Checkout Page (checkout.html)
    - [x] Verify checkout page rendering (order summary matches).
    - [x] Test form validation (required fields validation).
    - [x] Test order submission (order success alert and cart clearing).
    - [x] Verify cart items table, subtotal, shipping fee, 8% VAT, and total.
    - [x] Test quantity modification (+/-) and coupon code input.
    - [x] Click "TIẾN HÀNH THANH TOÁN" to navigate to checkout.
    - [x] Verify checkout page.
- [x] 6. Test Search & Other Pages
    - [x] Test search box on header. (Successfully searched and rendered mock products with SKU and category_name).
    - [x] Test login page (login.html). (Verified layout, credentials input, submission triggers toast and redirects to account.html).
    - [x] Test register page (register.html). (Verified input form, terms checkbox, submission triggers toast and redirects to login.html).
    - [x] Test account page (account.html). (Verified profile info tab, address tab, order history table, and update profile toast notification).
    - [x] Test blog page (blog.html) & article detail (blog-detail.html). (Verified project cards grid, article content layout, and back navigation).
    - [x] Test policy page (policy.html). (Verified terms, warranty policies, and section layout).

## Notes & Issues
- **CORS Error**: Opened site via `file:///` protocol. The browser blocks `fetch()` requests to `data/products.json` due to CORS unless served via local HTTP server.
- **Local Server**: Local server ports `8000`/`8080` can be used to serve files over HTTP when running locally.
- **Image Assets**: External images from `https://static.cytron.io/` are rendered according to HTML templates; fallback placeholders or local assets can be used where network constraints apply.
- **Global & Module Functions**: Functions across header, cart, navbar, search, product detail, and auth forms are verified and operating as expected.
- **Test Automation Status**: All pages in the test suite (`index.html`, `products.html`, `product-detail.html`, `cart.html`, `checkout.html`, `search.html`, `login.html`, `register.html`, `account.html`, `blog.html`, `blog-detail.html`, `policy.html`) have been systematically tested and verified.




