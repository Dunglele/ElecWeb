import { useTranslation } from 'react-i18next';
import clsx from 'clsx';
import { formatPrice } from '@/utils/formatters';

export default function PriceBreaks({ priceBreaks = [], currentQty = 0 }) {
    const { t } = useTranslation();
    if (!priceBreaks.length) return null;

    return (
        <div className="rounded-xl border border-surface-200 dark:border-surface-700 overflow-hidden">
            <table className="w-full text-sm">
                <thead>
                    <tr className="bg-surface-50 dark:bg-surface-800">
                        <th className="px-4 py-2.5 text-left font-medium text-surface-600 dark:text-surface-400">{t('product.quantity')}</th>
                        <th className="px-4 py-2.5 text-right font-medium text-surface-600 dark:text-surface-400">{t('product.unitPrice')}</th>
                    </tr>
                </thead>
                <tbody>
                    {priceBreaks.map((tier, idx) => {
                        const isActive = currentQty >= tier.minQty && (idx === priceBreaks.length - 1 || currentQty < priceBreaks[idx + 1]?.minQty);
                        return (
                            <tr key={tier.minQty} className={clsx('border-t border-surface-100 dark:border-surface-800 transition-colors',
                                isActive && 'bg-brand-50 dark:bg-brand-950')}>
                                <td className={clsx('px-4 py-2', isActive && 'font-semibold text-brand-700 dark:text-brand-400')}>
                                    {tier.minQty}+
                                </td>
                                <td className={clsx('px-4 py-2 text-right', isActive ? 'font-bold text-brand-600 dark:text-brand-400' : 'text-surface-700 dark:text-surface-300')}>
                                    {formatPrice(tier.unitPrice)}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}
