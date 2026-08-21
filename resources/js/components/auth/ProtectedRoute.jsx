import { Navigate } from 'react-router-dom';
import useAuthStore from '@/stores/useAuthStore';
import { PageSpinner } from '@/components/ui/Spinner';

export default function ProtectedRoute({ children }) {
    const { isAuthenticated, isLoading } = useAuthStore();
    if (isLoading) return <PageSpinner />;
    if (!isAuthenticated) return <Navigate to="/login" replace />;
    return children;
}
