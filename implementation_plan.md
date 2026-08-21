# ElecWeb — Frontend Architecture for Electronics E-Commerce

## Background

The workspace contains a fresh **Laravel 13** project with **Vite 8 + TailwindCSS 4** already configured. The user's requirement is to build a **React SPA frontend** for an electronics e-commerce website, with the backend being a **FastAPI** server (separate from this Laravel project). 

> [!IMPORTANT]
> **Architecture Decision**: Since the backend is FastAPI (not Laravel), we will use this Laravel project purely as a **frontend build/hosting shell**. The React SPA will be built via Vite and served as static assets. All API calls go to the FastAPI backend.

---

## User Review Required

> [!IMPORTANT]
> **State Management**: I recommend **Zustand** over Redux. It's simpler, has less boilerplate, and is perfect for this scale. The user listed both as options — please confirm.

> [!IMPORTANT]  
> **FastAPI Backend URL**: We need a base URL for the API. I'll default to `VITE_API_BASE_URL=http://localhost:8000/api/v1` — please confirm or provide the correct URL.

> [!WARNING]
> **Laravel vs Pure Vite**: The current project is a Laravel app. We have two approaches:
> 1. **Keep Laravel as shell** — React is mounted in a Blade template, Laravel handles SSR/routing fallback. Simpler deployment.
> 2. **Convert to pure Vite React app** — Remove Laravel entirely. Cleaner but requires separate hosting setup.
> 
> I recommend **Option 1** (keep Laravel as shell) since it's already set up and can serve as a fallback router + future API proxy.

---

## Open Questions

1. **Payment Gateway**: Which payment provider should we integrate? (VNPay, MoMo, Stripe, etc.) — For now I'll create a generic checkout flow with pluggable payment.
2. **Authentication**: Should auth go through FastAPI or Laravel? I'll assume **FastAPI handles auth** (JWT tokens).
3. **Image/Asset CDN**: Are product images served from FastAPI or a separate CDN? I'll use the API response URL directly.

---

## Proposed Architecture

### Tech Stack
| Layer | Technology | Version |
|-------|-----------|---------|
| UI Framework | React | 19.x |
| Styling | TailwindCSS | 4.x (already installed) |
| State Management | Zustand | 5.x |
| Routing | React Router | 7.x |
| i18n | react-i18next | 15.x |
| HTTP Client | Axios | 1.x |
| PDF Viewer | @react-pdf-viewer/core | 4.x |
| Form Handling | React Hook Form | 7.x |
| Icons | Lucide React | latest |
| Build | Vite | 8.x (already installed) |

### Folder Structure
```
resources/js/
├── main.jsx                    # React entry point
├── App.jsx                     # Root component with Router + Providers
├── index.css                   # TailwindCSS imports + custom styles
│
├── components/                 # Reusable UI components
│   ├── layout/
│   │   ├── Header.jsx          # Top nav + search + cart icon + lang switcher
│   │   ├── Footer.jsx          # Footer with links, newsletter
│   │   ├── Sidebar.jsx         # Category navigation sidebar
│   │   ├── Breadcrumb.jsx      # Dynamic breadcrumb
│   │   ├── MobileMenu.jsx      # Hamburger menu for mobile
│   │   └── Layout.jsx          # Main layout wrapper
│   │
│   ├── product/
│   │   ├── ProductCard.jsx     # Product card for grid/list views
│   │   ├── ProductGrid.jsx     # Grid of ProductCards with pagination
│   │   ├── FilterPanel.jsx     # Parametric search filters
│   │   ├── DatasheetViewer.jsx # PDF datasheet viewer
│   │   ├── PriceBreaks.jsx     # Tiered pricing table
│   │   ├── StockIndicator.jsx  # Stock level badge
│   │   └── SpecsTable.jsx      # Product specifications table
│   │
│   ├── cart/
│   │   ├── CartItem.jsx        # Single cart line item
│   │   ├── CartSummary.jsx     # Cart totals + checkout button
│   │   └── CartDrawer.jsx      # Slide-out cart panel
│   │
│   ├── rfq/
│   │   ├── RFQForm.jsx         # Request for Quote form
│   │   ├── RFQItemRow.jsx      # Individual RFQ line item
│   │   └── RFQHistory.jsx      # Past RFQ requests list
│   │
│   ├── auth/
│   │   ├── LoginForm.jsx       # Login form
│   │   ├── RegisterForm.jsx    # Registration form
│   │   └── ProtectedRoute.jsx  # Auth guard wrapper
│   │
│   └── ui/
│       ├── Button.jsx          # Reusable button component
│       ├── Input.jsx           # Styled input component
│       ├── Select.jsx          # Dropdown select
│       ├── Modal.jsx           # Modal dialog
│       ├── Spinner.jsx         # Loading spinner
│       ├── Badge.jsx           # Status badge
│       ├── Toast.jsx           # Toast notifications
│       ├── ThemeToggle.jsx     # Dark/light mode toggle
│       └── ErrorBoundary.jsx   # Error boundary wrapper
│
├── pages/
│   ├── HomePage.jsx            # Landing page with featured categories
│   ├── CategoryPage.jsx        # Category listing with parametric search
│   ├── ProductPage.jsx         # Product detail page
│   ├── CartPage.jsx            # Full cart page
│   ├── CheckoutPage.jsx        # Checkout flow
│   ├── RFQPage.jsx             # RFQ submission page
│   ├── LoginPage.jsx           # Login page
│   ├── RegisterPage.jsx        # Register page
│   ├── AccountPage.jsx         # User account dashboard
│   ├── OrdersPage.jsx          # Order history
│   ├── SearchResultsPage.jsx   # Search results
│   └── NotFoundPage.jsx        # 404 page
│
├── stores/                     # Zustand state stores
│   ├── useAuthStore.js         # Auth state + JWT management
│   ├── useCartStore.js         # Cart state + persistence
│   ├── useProductStore.js      # Product/category data cache
│   ├── useFilterStore.js       # Parametric filter state
│   ├── useThemeStore.js        # Dark/light mode preference
│   └── useUIStore.js           # UI state (drawers, modals, toasts)
│
├── services/                   # API service layer
│   ├── api.js                  # Axios instance with interceptors
│   ├── authService.js          # Auth API calls
│   ├── productService.js       # Product/category API calls
│   ├── cartService.js          # Cart API calls
│   ├── orderService.js         # Order API calls
│   └── rfqService.js           # RFQ API calls
│
├── hooks/                      # Custom React hooks
│   ├── useProducts.js          # Product data fetching hook
│   ├── useCategories.js        # Category fetching hook
│   ├── useDebounce.js          # Debounce utility hook
│   └── useMediaQuery.js        # Responsive breakpoint hook
│
├── i18n/                       # Internationalization
│   ├── index.js                # i18next config
│   ├── vi.json                 # Vietnamese translations
│   └── en.json                 # English translations
│
└── utils/
    ├── formatters.js           # Price, number, date formatting
    ├── validators.js           # Form validation helpers
    └── constants.js            # App-wide constants
```

---

## Proposed Changes

### Phase 1: Foundation — Dependencies & Build Config

#### [MODIFY] [package.json](file:///home/qdung/Lerd/ElecWeb/package.json)
Add React ecosystem dependencies:
```json
{
  "dependencies": {
    "react": "^19.0.0",
    "react-dom": "^19.0.0",
    "react-router": "^7.0.0",
    "zustand": "^5.0.0",
    "axios": "^1.7.0",
    "react-i18next": "^15.0.0",
    "i18next": "^24.0.0",
    "i18next-browser-languagedetector": "^8.0.0",
    "react-hook-form": "^7.50.0",
    "lucide-react": "^0.400.0",
    "@react-pdf-viewer/core": "^4.0.0",
    "@react-pdf-viewer/default-layout": "^4.0.0",
    "pdfjs-dist": "^4.0.0",
    "clsx": "^2.1.0"
  },
  "devDependencies": {
    "@vitejs/plugin-react": "^4.0.0"
    // ... existing deps
  }
}
```

#### [MODIFY] [vite.config.js](file:///home/qdung/Lerd/ElecWeb/vite.config.js)
Add React plugin, update entry point to `resources/js/main.jsx`.

#### [MODIFY] [.env](file:///home/qdung/Lerd/ElecWeb/.env)
Add `VITE_API_BASE_URL=http://localhost:8000/api/v1`.

---

### Phase 2: React Entry Point & Routing

#### [NEW] resources/js/main.jsx
React DOM entry — renders `<App />` into a root element.

#### [NEW] resources/js/App.jsx
Root component with:
- `<BrowserRouter>` for routing
- `<I18nextProvider>` for translations
- Theme context for dark mode
- Route definitions for all pages
- `<Layout>` wrapper with Header/Footer

#### [MODIFY] resources/views/welcome.blade.php
Replace with a minimal Blade template that just has a `<div id="app">` and loads the Vite React bundle.

---

### Phase 3: Design System & Layout Components

#### [NEW] resources/js/index.css
TailwindCSS 4 imports with custom theme tokens:
- Color palette (electric blue, dark slate, accent green)
- Dark mode CSS variables
- Custom component classes
- Animation keyframes

#### [NEW] resources/js/components/layout/Header.jsx
- Sticky top navigation
- Logo + global search bar + cart icon (with badge)
- Language switcher (VI/EN)
- Dark mode toggle
- User dropdown (login/account)
- Responsive: collapses to hamburger on mobile

#### [NEW] resources/js/components/layout/Footer.jsx
- Multi-column footer with category links, contact info
- Newsletter signup
- Social links

#### [NEW] resources/js/components/layout/Breadcrumb.jsx
- Dynamic breadcrumb from route metadata
- Schema.org structured data for SEO

#### [NEW] resources/js/components/layout/Layout.jsx
- Layout wrapper: Header → main content → Footer
- Sidebar for category pages

#### [NEW] resources/js/components/layout/Sidebar.jsx
- Category tree navigation with expandable sections
- Active category highlighting

#### [NEW] resources/js/components/layout/MobileMenu.jsx
- Full-screen mobile menu with categories and navigation

---

### Phase 4: Core Product Components

#### [NEW] resources/js/components/product/ProductCard.jsx
```
Features:
- Product image with hover zoom effect
- Part number, manufacturer, brief description
- Price (with tiered pricing indicator)
- Stock status badge (In Stock/Low Stock/Out of Stock)
- Quick "Add to Cart" button
- Responsive: grid card on desktop, list row on mobile
- Glassmorphism card effect in dark mode
```

#### [NEW] resources/js/components/product/FilterPanel.jsx
```
Parametric Search Features:
- Dynamic filter groups from API (voltage, capacitance, package, etc.)
- Checkbox filters for categorical values
- Range sliders for numeric values (min-max voltage, etc.)
- Active filter chips with "x" to remove
- "Clear All" button
- Filter count indicator
- Collapsible sections
- URL query parameter sync (shareable filter URLs)
```

#### [NEW] resources/js/components/product/DatasheetViewer.jsx
```
Features:
- Embedded PDF viewer for datasheets
- Download button
- Full-screen toggle
- Page navigation
- Fallback link if PDF can't be rendered
```

#### [NEW] resources/js/components/product/PriceBreaks.jsx
- Tiered pricing table (qty → price per unit)
- Highlight current tier based on quantity in cart

#### [NEW] resources/js/components/product/StockIndicator.jsx
- Color-coded stock badge (green/yellow/red)
- Lead time info for out-of-stock items

#### [NEW] resources/js/components/product/SpecsTable.jsx
- Key-value specifications table
- Grouped by category (Electrical, Physical, Environmental)

#### [NEW] resources/js/components/product/ProductGrid.jsx
- Grid/list view toggle
- Pagination with page size selector
- Sort options (price, relevance, part number)

---

### Phase 5: State Management (Zustand Stores)

#### [NEW] resources/js/stores/useAuthStore.js
```
State: user, token, isAuthenticated, isLoading
Actions: login, register, logout, refreshToken, checkAuth
Persistence: JWT in localStorage with auto-refresh
```

#### [NEW] resources/js/stores/useCartStore.js
```
State: items[], totalItems, totalPrice
Actions: addItem, removeItem, updateQuantity, clearCart
Persistence: localStorage for guest cart, API sync for logged-in users
Computed: subtotal, itemCount
```

#### [NEW] resources/js/stores/useProductStore.js
```
State: categories[], featuredProducts[], currentProduct
Actions: fetchCategories, fetchFeaturedProducts, fetchProduct
Caching: in-memory cache with TTL
```

#### [NEW] resources/js/stores/useFilterStore.js
```
State: availableFilters, activeFilters, sortBy, page, pageSize
Actions: setFilter, removeFilter, clearFilters, setSort, setPage
URL sync: read/write filters to URL query params
```

#### [NEW] resources/js/stores/useThemeStore.js
```
State: theme ('light' | 'dark' | 'system')
Actions: toggleTheme, setTheme
Persistence: localStorage, system preference detection
```

#### [NEW] resources/js/stores/useUIStore.js
```
State: isCartDrawerOpen, isMobileMenuOpen, toasts[]
Actions: openCartDrawer, closeCartDrawer, addToast, removeToast
```

---

### Phase 6: API Service Layer

#### [NEW] resources/js/services/api.js
- Axios instance with base URL from env
- Request interceptor: attach JWT token
- Response interceptor: handle 401 (auto-refresh), 422 (validation errors), 500
- Retry logic for network errors

#### [NEW] resources/js/services/productService.js
```
- getCategories()
- getProducts(filters, sort, page)
- getProduct(slug)
- getDatasheet(productId)
- searchProducts(query)
```

#### [NEW] resources/js/services/authService.js
```
- login(email, password)
- register(data)
- logout()
- refreshToken()
- getProfile()
```

#### [NEW] resources/js/services/cartService.js, orderService.js, rfqService.js
Standard CRUD operations for each domain.

---

### Phase 7: i18n (Internationalization)

#### [NEW] resources/js/i18n/index.js
- i18next init with browser language detection
- Fallback to Vietnamese
- Lazy loading of translation bundles

#### [NEW] resources/js/i18n/vi.json
Full Vietnamese translations for all UI strings (~200+ keys organized by namespace).

#### [NEW] resources/js/i18n/en.json
Full English translations.

**Example structure:**
```json
{
  "nav": { "home": "Trang chủ", "categories": "Danh mục", "cart": "Giỏ hàng" },
  "product": { "addToCart": "Thêm vào giỏ", "datasheet": "Datasheet", "inStock": "Còn hàng" },
  "filter": { "voltage": "Điện áp", "capacitance": "Dung lượng", "package": "Package" },
  "rfq": { "title": "Yêu cầu báo giá", "submit": "Gửi yêu cầu" }
}
```

---

### Phase 8: Pages

#### [NEW] resources/js/pages/HomePage.jsx
- Hero banner with search bar
- Featured categories (grid of category cards with icons)
- New products carousel
- Top selling products
- Brand logos strip
- Call-to-action for bulk orders (RFQ)

#### [NEW] resources/js/pages/CategoryPage.jsx
- Breadcrumb navigation
- Sidebar with FilterPanel (parametric search)
- ProductGrid with active filters display
- URL-synced filters

#### [NEW] resources/js/pages/ProductPage.jsx
- Product image gallery
- Part number, manufacturer, description
- SpecsTable
- PriceBreaks table
- StockIndicator
- Add to Cart with quantity selector
- DatasheetViewer tab
- Certifications tab
- Related products

#### [NEW] resources/js/pages/CartPage.jsx, CheckoutPage.jsx
- Cart items with quantity edit
- Checkout form (shipping, billing, payment method)

#### [NEW] resources/js/pages/RFQPage.jsx
- Multi-line RFQ form (part number, qty, target price)
- File upload for BOM
- Contact info

#### [NEW] resources/js/pages/LoginPage.jsx, RegisterPage.jsx, AccountPage.jsx, OrdersPage.jsx

#### [NEW] resources/js/pages/SearchResultsPage.jsx, NotFoundPage.jsx

---

### Phase 9: UI Components & Utilities

#### [NEW] resources/js/components/ui/Button.jsx
- Variants: primary, secondary, outline, ghost, danger
- Sizes: sm, md, lg
- Loading state with spinner
- Icon support

#### [NEW] resources/js/components/ui/Input.jsx, Select.jsx, Modal.jsx, Spinner.jsx, Badge.jsx, Toast.jsx, ThemeToggle.jsx, ErrorBoundary.jsx

#### [NEW] resources/js/components/cart/CartDrawer.jsx, CartItem.jsx, CartSummary.jsx

#### [NEW] resources/js/components/rfq/RFQForm.jsx, RFQItemRow.jsx, RFQHistory.jsx

#### [NEW] resources/js/components/auth/LoginForm.jsx, RegisterForm.jsx, ProtectedRoute.jsx

#### [NEW] resources/js/hooks/useProducts.js, useCategories.js, useDebounce.js, useMediaQuery.js

#### [NEW] resources/js/utils/formatters.js, validators.js, constants.js

---

## Key Design Decisions

### Parametric Search
- Filters are defined by the API (each category has its own set of parameters)
- Filter state is stored in URL query params for shareability
- Debounced API calls on filter change
- Server-side filtering (API handles the heavy lifting)

### Datasheet Viewer
- Uses `@react-pdf-viewer/core` for in-browser PDF rendering
- Falls back to download link on mobile or unsupported browsers
- Caches datasheet URLs in Zustand store

### RFQ System
- Multi-line form where users can add multiple parts
- BOM (Bill of Materials) file upload support
- RFQ history with status tracking (Pending → Quoted → Accepted/Rejected)

### Dark Mode
- CSS custom properties toggled via `dark` class on `<html>`
- Zustand store persists preference to localStorage
- System preference detection via `prefers-color-scheme`
- Smooth transition between themes

### Responsive Design
- Mobile-first approach with TailwindCSS breakpoints
- Hamburger menu replaces navbar on mobile
- Filter panel becomes a slide-in drawer on mobile
- Product cards switch from grid to list on small screens

---

## Verification Plan

### Automated Tests
```bash
# Install dependencies
npm install

# Build check — ensure no TypeScript/compilation errors
npm run build

# Start dev server and verify HMR works
npm run dev
```

### Browser Verification
- Open the dev server URL in browser
- Navigate through: Home → Category → Product → Cart → Checkout
- Toggle dark mode
- Switch language VI ↔ EN
- Test responsive design at mobile/tablet/desktop breakpoints
- Verify filter panel URL sync (copy URL with filters, paste in new tab)

### Manual Verification
- Verify all mock data renders correctly
- Check loading states and error boundaries
- Test keyboard navigation and basic accessibility
- Verify cart persistence across page refreshes
