import { useTranslation } from 'react-i18next';
import { X, ShoppingCart, ArrowRight } from 'lucide-react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import useUIStore from '@/stores/useUIStore';
import useCartStore from '@/stores/useCartStore';
import CartItem from './CartItem';
import Button from '@/components/ui/Button';
import { formatPrice } from '@/utils/formatters';

export default function CartDrawer() {
    const { t } = useTranslation();
    const { isCartDrawerOpen, closeCartDrawer } = useUIStore();
    const { items, getSubtotal, getItemCount } = useCartStore();
    const subtotal = getSubtotal();
    const count = getItemCount();

    return (
        <>
            {isCartDrawerOpen && <div className="fixed inset-0 z-50 bg-surface-950/60 backdrop-blur-sm animate-fade-in" onClick={closeCartDrawer} />}
            <div className={clsx('fixed inset-y-0 right-0 z-50 w-full max-w-md bg-white dark:bg-surface-900 shadow-2xl flex flex-col transform transition-transform duration-300 ease-out',
                isCartDrawerOpen ? 'translate-x-0' : 'translate-x-full')}>
                {/* Header */}
                <div className="flex items-center justify-between px-6 py-4 border-b border-surface-200 dark:border-surface-700">
                    <div className="flex items-center gap-2">
                        <ShoppingCart className="w-5 h-5 text-brand-600 dark:text-brand-400" />
                        <h2 className="text-lg font-semibold text-surface-900 dark:text-surface-100">{t('cart.title')}</h2>
                        {count > 0 && <span className="px-2 py-0.5 text-xs font-medium bg-brand-100 text-brand-700 rounded-full dark:bg-brand-900 dark:text-brand-300">{count}</span>}
                    </div>
                    <button onClick={closeCartDrawer} className="p-1.5 rounded-lg text-surface-400 hover:bg-surface-100 dark:hover:bg-surface-800 transition-colors"><X className="w-5 h-5" /></button>
                </div>
                {/* Items */}
                <div className="flex-1 overflow-y-auto px-6 py-4">
                    {items.length === 0 ? (
                        <div className="flex flex-col items-center justify-center h-full text-center">
                            <ShoppingCart className="w-16 h-16 text-surface-200 dark:text-surface-700 mb-4" />
                            <p className="font-medium text-surface-900 dark:text-surface-100">{t('cart.empty')}</p>
                            <p className="text-sm text-surface-500 mt-1">{t('cart.emptyMessage')}</p>
                            <Button variant="outline" className="mt-4" onClick={closeCartDrawer}>{t('cart.continueShopping')}</Button>
                        </div>
                    ) : (
                        <div className="space-y-4">{items.map((item) => <CartItem key={item.product.id} item={item} />)}</div>
                    )}
                </div>
                {/* Footer */}
                {items.length > 0 && (
                    <div className="px-6 py-4 border-t border-surface-200 dark:border-surface-700 space-y-3">
                        <div className="flex justify-between text-sm"><span className="text-surface-500">{t('cart.subtotal')}</span><span className="font-bold text-surface-900 dark:text-surface-100">{formatPrice(subtotal)}</span></div>
                        <Link to="/checkout" onClick={closeCartDrawer}>
                            <Button variant="primary" size="lg" className="w-full" iconRight={ArrowRight}>{t('cart.checkout')}</Button>
                        </Link>
                        <Link to="/cart" onClick={closeCartDrawer} className="block text-center text-sm text-brand-600 dark:text-brand-400 hover:underline">{t('cart.title')}</Link>
                    </div>
                )}
            </div>
        </>
    );
}
