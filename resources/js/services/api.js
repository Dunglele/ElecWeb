import axios from 'axios';
import { API_BASE_URL } from '@/utils/constants';

const api = axios.create({
    baseURL: API_BASE_URL,
    timeout: 15000,
    headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
    },
});

// ── Request Interceptor: attach JWT ──
api.interceptors.request.use(
    (config) => {
        const token = localStorage.getItem('elecweb-token');
        if (token) {
            config.headers.Authorization = `Bearer ${token}`;
        }
        return config;
    },
    (error) => Promise.reject(error),
);

// ── Response Interceptor: error handling ──
api.interceptors.response.use(
    (response) => response,
    async (error) => {
        const originalRequest = error.config;

        // Auto-refresh on 401
        if (error.response?.status === 401 && !originalRequest._retry) {
            originalRequest._retry = true;
            try {
                const refreshToken = localStorage.getItem('elecweb-refresh-token');
                if (refreshToken) {
                    const { data } = await axios.post(`${API_BASE_URL}/auth/refresh`, {
                        refresh_token: refreshToken,
                    });
                    localStorage.setItem('elecweb-token', data.access_token);
                    originalRequest.headers.Authorization = `Bearer ${data.access_token}`;
                    return api(originalRequest);
                }
            } catch {
                localStorage.removeItem('elecweb-token');
                localStorage.removeItem('elecweb-refresh-token');
                window.location.href = '/login';
            }
        }

        return Promise.reject(error);
    },
);

export default api;
