import api from './api';

const authService = {
    async login(email, password) {
        const { data } = await api.post('/auth/login', { email, password });
        localStorage.setItem('elecweb-token', data.access_token);
        if (data.refresh_token) {
            localStorage.setItem('elecweb-refresh-token', data.refresh_token);
        }
        return data;
    },

    async register(userData) {
        const { data } = await api.post('/auth/register', userData);
        return data;
    },

    async logout() {
        try {
            await api.post('/auth/logout');
        } finally {
            localStorage.removeItem('elecweb-token');
            localStorage.removeItem('elecweb-refresh-token');
        }
    },

    async getProfile() {
        const { data } = await api.get('/auth/me');
        return data;
    },

    async updateProfile(profileData) {
        const { data } = await api.put('/auth/me', profileData);
        return data;
    },

    async changePassword(passwordData) {
        const { data } = await api.put('/auth/change-password', passwordData);
        return data;
    },
};

export default authService;
