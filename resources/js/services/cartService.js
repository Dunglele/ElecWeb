import api from './api';

const cartService = {
    async getCart() {
        const { data } = await api.get('/cart');
        return data;
    },

    async addItem(productId, quantity = 1) {
        const { data } = await api.post('/cart/items', { product_id: productId, quantity });
        return data;
    },

    async updateItemQuantity(itemId, quantity) {
        const { data } = await api.put(`/cart/items/${itemId}`, { quantity });
        return data;
    },

    async removeItem(itemId) {
        const { data } = await api.delete(`/cart/items/${itemId}`);
        return data;
    },

    async clearCart() {
        const { data } = await api.delete('/cart');
        return data;
    },
};

export default cartService;
