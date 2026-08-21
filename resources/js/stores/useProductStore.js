import { create } from 'zustand';
import productService from '@/services/productService';

const useProductStore = create((set) => ({
    categories: [],
    featuredProducts: [],
    newProducts: [],
    currentProduct: null,
    isLoading: false,
    error: null,

    fetchCategories: async () => {
        set({ isLoading: true });
        try {
            const data = await productService.getCategories();
            set({ categories: data, isLoading: false });
        } catch (error) {
            set({ error: error.message, isLoading: false });
        }
    },

    fetchFeaturedProducts: async () => {
        set({ isLoading: true });
        try {
            const data = await productService.getFeaturedProducts();
            set({ featuredProducts: data, isLoading: false });
        } catch (error) {
            set({ error: error.message, isLoading: false });
        }
    },

    fetchNewProducts: async () => {
        try {
            const data = await productService.getNewProducts();
            set({ newProducts: data });
        } catch (error) {
            set({ error: error.message });
        }
    },

    fetchProduct: async (slug) => {
        set({ isLoading: true, currentProduct: null });
        try {
            const data = await productService.getProduct(slug);
            set({ currentProduct: data, isLoading: false });
        } catch (error) {
            set({ error: error.message, isLoading: false });
        }
    },

    clearCurrentProduct: () => set({ currentProduct: null }),
}));

export default useProductStore;
