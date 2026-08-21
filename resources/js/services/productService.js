import api from './api';

const productService = {
    /**
     * Get all categories
     */
    async getCategories() {
        const { data } = await api.get('/categories');
        return data;
    },

    /**
     * Get single category with available filters
     * @param {string} slug
     */
    async getCategory(slug) {
        const { data } = await api.get(`/categories/${slug}`);
        return data;
    },

    /**
     * Get products with parametric search filters
     * @param {Object} params - { category, filters, sort, page, pageSize, search }
     */
    async getProducts(params = {}) {
        const { data } = await api.get('/products', { params });
        return data;
    },

    /**
     * Get single product by slug
     * @param {string} slug
     */
    async getProduct(slug) {
        const { data } = await api.get(`/products/${slug}`);
        return data;
    },

    /**
     * Get product datasheet URL
     * @param {string} productId
     */
    async getDatasheet(productId) {
        const { data } = await api.get(`/products/${productId}/datasheet`);
        return data;
    },

    /**
     * Search products by query
     * @param {string} query
     * @param {number} [limit]
     */
    async searchProducts(query, limit = 10) {
        const { data } = await api.get('/products/search', { params: { q: query, limit } });
        return data;
    },

    /**
     * Get featured/promoted products
     */
    async getFeaturedProducts() {
        const { data } = await api.get('/products/featured');
        return data;
    },

    /**
     * Get new products
     */
    async getNewProducts() {
        const { data } = await api.get('/products/new');
        return data;
    },

    /**
     * Get available filter options for a category
     * @param {string} categorySlug
     */
    async getFilterOptions(categorySlug) {
        const { data } = await api.get(`/categories/${categorySlug}/filters`);
        return data;
    },
};

export default productService;
