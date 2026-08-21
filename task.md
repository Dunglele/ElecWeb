# ElecWeb — Implementation Tasks

## Phase 1: Foundation — Dependencies & Build Config
- [ ] Update package.json with React dependencies
- [ ] Install npm packages
- [ ] Update vite.config.js with React plugin
- [ ] Add VITE_API_BASE_URL to .env

## Phase 2: React Entry Point & Routing
- [ ] Create main.jsx entry point
- [ ] Create App.jsx with routing
- [ ] Update welcome.blade.php as SPA shell

## Phase 3: Design System & Layout Components
- [ ] Create index.css with theme tokens
- [ ] Create Header.jsx
- [ ] Create Footer.jsx
- [ ] Create Breadcrumb.jsx
- [ ] Create Layout.jsx
- [ ] Create Sidebar.jsx
- [ ] Create MobileMenu.jsx

## Phase 4: Core Product Components
- [ ] Create ProductCard.jsx
- [ ] Create FilterPanel.jsx
- [ ] Create DatasheetViewer.jsx
- [ ] Create PriceBreaks.jsx
- [ ] Create StockIndicator.jsx
- [ ] Create SpecsTable.jsx
- [ ] Create ProductGrid.jsx

## Phase 5: State Management (Zustand Stores)
- [ ] Create useAuthStore.js
- [ ] Create useCartStore.js
- [ ] Create useProductStore.js
- [ ] Create useFilterStore.js
- [ ] Create useThemeStore.js
- [ ] Create useUIStore.js

## Phase 6: API Service Layer
- [ ] Create api.js (Axios instance)
- [ ] Create productService.js
- [ ] Create authService.js
- [ ] Create cartService.js
- [ ] Create orderService.js
- [ ] Create rfqService.js

## Phase 7: i18n
- [ ] Create i18n/index.js config
- [ ] Create vi.json translations
- [ ] Create en.json translations

## Phase 8: Pages
- [ ] Create HomePage.jsx
- [ ] Create CategoryPage.jsx
- [ ] Create ProductPage.jsx
- [ ] Create CartPage.jsx
- [ ] Create CheckoutPage.jsx
- [ ] Create RFQPage.jsx
- [ ] Create LoginPage.jsx
- [ ] Create RegisterPage.jsx
- [ ] Create AccountPage.jsx
- [ ] Create OrdersPage.jsx
- [ ] Create SearchResultsPage.jsx
- [ ] Create NotFoundPage.jsx

## Phase 9: UI Components & Utilities
- [ ] Create Button.jsx
- [ ] Create Input.jsx, Select.jsx
- [ ] Create Modal.jsx, Spinner.jsx, Badge.jsx
- [ ] Create Toast.jsx, ThemeToggle.jsx
- [ ] Create ErrorBoundary.jsx
- [ ] Create CartDrawer.jsx, CartItem.jsx, CartSummary.jsx
- [ ] Create RFQForm.jsx, RFQItemRow.jsx, RFQHistory.jsx
- [ ] Create LoginForm.jsx, RegisterForm.jsx, ProtectedRoute.jsx
- [ ] Create hooks (useProducts, useCategories, useDebounce, useMediaQuery)
- [ ] Create utils (formatters, validators, constants)

## Phase 10: Verification
- [ ] npm run build succeeds
- [ ] Dev server runs and renders
- [ ] Browser walkthrough
