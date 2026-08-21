import api from './api';

const orderService = {
    async createOrder(orderData) {
        const { data } = await api.post('/orders', orderData);
        return data;
    },

    async getOrders(params = {}) {
        const { data } = await api.get('/orders', { params });
        return data;
    },

    async getOrder(orderId) {
        const { data } = await api.get(`/orders/${orderId}`);
        return data;
    },

    async cancelOrder(orderId) {
        const { data } = await api.put(`/orders/${orderId}/cancel`);
        return data;
    },
};

export default orderService;
