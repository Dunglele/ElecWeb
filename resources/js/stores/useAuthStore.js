import { create } from 'zustand';
import authService from '@/services/authService';

const useAuthStore = create((set, get) => ({
    user: null,
    isAuthenticated: false,
    isLoading: false,
    error: null,

    login: async (email, password) => {
        set({ isLoading: true, error: null });
        try {
            const data = await authService.login(email, password);
            set({ user: data.user, isAuthenticated: true, isLoading: false });
            return data;
        } catch (error) {
            const message = error.response?.data?.detail || 'Login failed';
            set({ error: message, isLoading: false });
            throw error;
        }
    },

    register: async (userData) => {
        set({ isLoading: true, error: null });
        try {
            const data = await authService.register(userData);
            set({ isLoading: false });
            return data;
        } catch (error) {
            const message = error.response?.data?.detail || 'Registration failed';
            set({ error: message, isLoading: false });
            throw error;
        }
    },

    logout: async () => {
        try {
            await authService.logout();
        } finally {
            set({ user: null, isAuthenticated: false });
        }
    },

    checkAuth: async () => {
        const token = localStorage.getItem('elecweb-token');
        if (!token) {
            set({ isAuthenticated: false, user: null });
            return;
        }
        try {
            const data = await authService.getProfile();
            set({ user: data, isAuthenticated: true });
        } catch {
            set({ user: null, isAuthenticated: false });
            localStorage.removeItem('elecweb-token');
        }
    },

    clearError: () => set({ error: null }),
}));

export default useAuthStore;
