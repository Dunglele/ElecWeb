import { create } from 'zustand';

const useUIStore = create((set) => ({
    isCartDrawerOpen: false,
    isMobileMenuOpen: false,
    isSidebarOpen: true,
    toasts: [],

    openCartDrawer: () => set({ isCartDrawerOpen: true }),
    closeCartDrawer: () => set({ isCartDrawerOpen: false }),
    toggleCartDrawer: () => set((s) => ({ isCartDrawerOpen: !s.isCartDrawerOpen })),

    openMobileMenu: () => set({ isMobileMenuOpen: true }),
    closeMobileMenu: () => set({ isMobileMenuOpen: false }),
    toggleMobileMenu: () => set((s) => ({ isMobileMenuOpen: !s.isMobileMenuOpen })),

    toggleSidebar: () => set((s) => ({ isSidebarOpen: !s.isSidebarOpen })),

    addToast: (toast) => {
        const id = Date.now() + Math.random();
        const newToast = { id, duration: 4000, ...toast };
        set((s) => ({ toasts: [...s.toasts, newToast] }));

        // Auto-remove
        setTimeout(() => {
            set((s) => ({ toasts: s.toasts.filter((t) => t.id !== id) }));
        }, newToast.duration);

        return id;
    },

    removeToast: (id) => {
        set((s) => ({ toasts: s.toasts.filter((t) => t.id !== id) }));
    },
}));

export default useUIStore;
