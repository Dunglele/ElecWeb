import { StrictMode, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import App from './App';
import ErrorBoundary from '@/components/ui/ErrorBoundary';
import useThemeStore from '@/stores/useThemeStore';
import useAuthStore from '@/stores/useAuthStore';
import '@/i18n'; // Init i18n
import './index.css';

function Root() {
    const initTheme = useThemeStore(s => s.initTheme);
    const checkAuth = useAuthStore(s => s.checkAuth);

    useEffect(() => {
        initTheme();
        checkAuth();
    }, [initTheme, checkAuth]);

    return (
        <BrowserRouter>
            <ErrorBoundary>
                <App />
            </ErrorBoundary>
        </BrowserRouter>
    );
}

const root = createRoot(document.getElementById('app'));
root.render(
    <StrictMode>
        <Root />
    </StrictMode>
);
