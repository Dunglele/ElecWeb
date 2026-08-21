import { useTranslation } from 'react-i18next';
import { Navigate } from 'react-router-dom';
import RegisterForm from '@/components/auth/RegisterForm';
import useAuthStore from '@/stores/useAuthStore';

export default function RegisterPage() {
    const { t } = useTranslation();
    const isAuthenticated = useAuthStore(s => s.isAuthenticated);

    if (isAuthenticated) {
        return <Navigate to="/account" replace />;
    }

    return (
        <div className="min-h-[80vh] flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8 bg-surface-50 dark:bg-surface-950">
            <div className="w-full max-w-md space-y-8">
                <div className="text-center">
                    <div className="w-12 h-12 rounded-xl gradient-brand flex items-center justify-center mx-auto mb-4">
                        <span className="text-white font-bold text-xl">E</span>
                    </div>
                    <h2 className="text-3xl font-bold tracking-tight text-surface-900 dark:text-surface-100">
                        {t('auth.register')}
                    </h2>
                    <p className="mt-2 text-sm text-surface-500">
                        Tạo tài khoản để quản lý đơn hàng và yêu cầu báo giá
                    </p>
                </div>
                
                <div className="glass-card p-8">
                    <RegisterForm />
                </div>
            </div>
        </div>
    );
}
