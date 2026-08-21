import { useTranslation } from 'react-i18next';
import { User, Mail, LogOut, FileText, Package } from 'lucide-react';
import { Link } from 'react-router-dom';
import useAuthStore from '@/stores/useAuthStore';
import Button from '@/components/ui/Button';

export default function AccountPage() {
    const { t } = useTranslation();
    const { user, logout } = useAuthStore();

    return (
        <div className="max-w-5xl mx-auto px-4 py-8">
            <h1 className="text-3xl font-bold text-surface-900 dark:text-surface-100 mb-8">{t('account.title')}</h1>
            
            <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                {/* Profile Card */}
                <div className="glass-card p-6 md:col-span-1 h-fit">
                    <div className="w-20 h-20 rounded-full bg-brand-100 dark:bg-brand-900/50 flex items-center justify-center mb-4 mx-auto">
                        <User className="w-10 h-10 text-brand-600 dark:text-brand-400" />
                    </div>
                    <div className="text-center mb-6">
                        <h2 className="text-xl font-bold text-surface-900 dark:text-surface-100">{user?.name || 'User'}</h2>
                        <div className="flex items-center justify-center gap-1.5 text-surface-500 mt-1">
                            <Mail className="w-4 h-4" />
                            <span className="text-sm">{user?.email || 'user@example.com'}</span>
                        </div>
                    </div>
                    
                    <Button variant="danger" className="w-full" icon={LogOut} onClick={logout}>
                        {t('nav.logout')}
                    </Button>
                </div>
                
                {/* Quick Actions */}
                <div className="md:col-span-2 space-y-4">
                    <h2 className="text-xl font-bold text-surface-900 dark:text-surface-100 mb-4">Hoạt động của bạn</h2>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Link to="/orders" className="glass-card p-6 hover:border-brand-300 dark:hover:border-brand-500/30 transition-colors group">
                            <Package className="w-8 h-8 text-brand-500 mb-3 group-hover:scale-110 transition-transform" />
                            <h3 className="font-semibold text-surface-900 dark:text-surface-100">{t('account.orders')}</h3>
                            <p className="text-sm text-surface-500 mt-1">Xem lịch sử mua hàng và theo dõi đơn hàng</p>
                        </Link>
                        
                        <div className="glass-card p-6 hover:border-brand-300 dark:hover:border-brand-500/30 transition-colors group cursor-pointer">
                            <FileText className="w-8 h-8 text-brand-500 mb-3 group-hover:scale-110 transition-transform" />
                            <h3 className="font-semibold text-surface-900 dark:text-surface-100">{t('account.rfqHistory')}</h3>
                            <p className="text-sm text-surface-500 mt-1">Quản lý các yêu cầu báo giá của bạn</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
