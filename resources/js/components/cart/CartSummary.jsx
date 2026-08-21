import { useTranslation } from 'react-i18next';
import { formatPrice } from '@/utils/formatters';
import useCartStore from '@/stores/useCartStore';

export default function CartSummary() {
    const { t } = useTranslation();
    const subtotal = useCartStore((s) => s.getSubtotal());
    const shipping = 0;
    const tax = Math.round(subtotal * 0.1);
    const total = subtotal + shipping + tax;

    return (
        <div className="glass-card p-6 space-y-3">
            <h3 className="font-semibold text-surface-900 dark:text-surface-100">{t('checkout.orderSummary')}</h3>
            <div className="space-y-2 text-sm">
                <div className="flex justify-between"><span className="text-surface-500">{t('cart.subtotal')}</span><span className="text-surface-900 dark:text-surface-100">{formatPrice(subtotal)}</span></div>
                <div className="flex justify-between"><span className="text-surface-500">{t('cart.shipping')}</span><span className="text-surface-900 dark:text-surface-100">{shipping === 0 ? 'Miễn phí' : formatPrice(shipping)}</span></div>
                <div className="flex justify-between"><span className="text-surface-500">{t('cart.tax')} (10%)</span><span className="text-surface-900 dark:text-surface-100">{formatPrice(tax)}</span></div>
            </div>
            <hr className="border-surface-200 dark:border-surface-700" />
            <div className="flex justify-between text-lg font-bold"><span className="text-surface-900 dark:text-surface-100">{t('cart.total')}</span><span className="text-brand-600 dark:text-brand-400">{formatPrice(total)}</span></div>
        </div>
    );
}
