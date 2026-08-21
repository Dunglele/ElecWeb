import { useEffect } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { X, ChevronRight } from 'lucide-react';
import clsx from 'clsx';
import useUIStore from '@/stores/useUIStore';
import ThemeToggle from '@/components/ui/ThemeToggle';

export default function MobileMenu() {
    const { t } = useTranslation();
    const { isMobileMenuOpen, closeMobileMenu } = useUIStore();

    useEffect(() => {
        document.body.style.overflow = isMobileMenuOpen ? 'hidden' : '';
        return () => { document.body.style.overflow = ''; };
    }, [isMobileMenuOpen]);

    const categories = ['capacitors','resistors','inductors','semiconductors','connectors','ics','sensors','displays','powerSupplies'];

    return (
        <>
            {isMobileMenuOpen && (
                <div className="fixed inset-0 z-50 bg-surface-950/60 backdrop-blur-sm animate-fade-in lg:hidden" onClick={closeMobileMenu} />
            )}
            <div className={clsx(
                'fixed inset-y-0 left-0 z-50 w-80 max-w-[85vw] bg-white dark:bg-surface-900 shadow-2xl lg:hidden transform transition-transform duration-300 ease-out',
                isMobileMenuOpen ? 'translate-x-0' : '-translate-x-full',
            )}>
                <div className="flex items-center justify-between p-4 border-b border-surface-200 dark:border-surface-700">
                    <span className="text-lg font-bold gradient-text">ElecWeb</span>
                    <button onClick={closeMobileMenu} className="p-1.5 rounded-lg text-surface-400 hover:bg-surface-100 dark:hover:bg-surface-800"><X className="w-5 h-5" /></button>
                </div>
                <nav className="flex-1 overflow-y-auto py-4">
                    <div className="px-4 space-y-1">
                        {[{to:'/',l:'nav.home'},{to:'/rfq',l:'nav.rfq'},{to:'/cart',l:'nav.cart'},{to:'/orders',l:'nav.orders'}].map(({to,l})=>(
                            <Link key={to} to={to} onClick={closeMobileMenu} className="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm text-surface-700 hover:bg-surface-50 hover:text-brand-600 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-brand-400 transition-colors">
                                <span>{t(l)}</span><ChevronRight className="w-4 h-4 text-surface-400" />
                            </Link>
                        ))}
                    </div>
                    <div className="mt-6 px-4">
                        <h3 className="text-xs font-semibold text-surface-400 uppercase tracking-wider mb-2">{t('categories.title')}</h3>
                        {categories.map((cat) => (
                            <Link key={cat} to={`/category/${cat}`} onClick={closeMobileMenu} className="flex items-center justify-between px-3 py-2 rounded-lg text-sm text-surface-700 hover:bg-surface-50 hover:text-brand-600 dark:text-surface-300 dark:hover:bg-surface-800 transition-colors">
                                <span>{t(`categories.${cat}`)}</span><ChevronRight className="w-4 h-4 text-surface-400" />
                            </Link>
                        ))}
                    </div>
                    <div className="mt-6 px-4"><ThemeToggle showLabel /></div>
                </nav>
            </div>
        </>
    );
}
