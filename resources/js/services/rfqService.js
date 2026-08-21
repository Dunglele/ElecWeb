import api from './api';

const rfqService = {
    async submitRFQ(rfqData) {
        const { data } = await api.post('/rfq', rfqData);
        return data;
    },

    async getRFQList(params = {}) {
        const { data } = await api.get('/rfq', { params });
        return data;
    },

    async getRFQ(rfqId) {
        const { data } = await api.get(`/rfq/${rfqId}`);
        return data;
    },

    async uploadBOM(file) {
        const formData = new FormData();
        formData.append('file', file);
        const { data } = await api.post('/rfq/upload-bom', formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        return data;
    },

    async acceptQuote(rfqId) {
        const { data } = await api.put(`/rfq/${rfqId}/accept`);
        return data;
    },

    async rejectQuote(rfqId) {
        const { data } = await api.put(`/rfq/${rfqId}/reject`);
        return data;
    },
};

export default rfqService;
