import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import { ShoppingCart, ArrowRight } from 'lucide-react';
import useCartStore from '@/stores/useCartStore';
import CartItem from '@/components/cart/CartItem';
import CartSummary from '@/components/cart/CartSummary';
import Button from '@/components/ui/Button';

export default function CartPage() {
    const { t } = useTranslation();
    const { items, clearCart } = useCartStore();
    const navigate = useNavigate();

    if (items.length === 0) {
        return (
            <div className="max-w-7xl mx-auto px-4 py-16 text-center">
                <ShoppingCart className="w-20 h-20 text-surface-200 dark:text-surface-700 mx-auto mb-6" />
                <h2 className="text-2xl font-bold text-surface-900 dark:text-surface-100 mb-2">{t('cart.empty')}</h2>
                <p className="text-surface-500 mb-8 max-w-md mx-auto">{t('cart.emptyMessage')}</p>
                <Link to="/">
                    <Button variant="primary" size="lg">{t('cart.continueShopping')}</Button>
                </Link>
            </div>
        );
    }

    return (
        <div className="max-w-7xl mx-auto px-4 py-8">
            <h1 className="text-3xl font-bold text-surface-900 dark:text-surface-100 mb-8">{t('cart.title')}</h1>
            
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-8">
                <div className="lg:col-span-8 space-y-4">
                    <div className="glass-card p-4 space-y-4">
                        {items.map((item) => (
                            <CartItem key={item.product.id} item={item} />
                        ))}
                    </div>
                    <div className="flex justify-between items-center px-2">
                        <Link to="/" className="text-sm font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">
                            ← {t('cart.continueShopping')}
                        </Link>
                        <button onClick={clearCart} className="text-sm font-medium text-danger-500 hover:text-danger-600">
                            Xóa toàn bộ
                        </button>
                    </div>
                </div>
                
                <div className="lg:col-span-4">
                    <div className="sticky top-24">
                        <CartSummary />
                        <Button 
                            variant="primary" 
                            size="xl" 
                            className="w-full mt-4" 
                            iconRight={ArrowRight}
                            onClick={() => navigate('/checkout')}
                        >
                            {t('cart.checkout')}
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    );
}
