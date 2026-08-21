import { useTranslation } from 'react-i18next';
import Badge from '@/components/ui/Badge';
import { STOCK_STATUS } from '@/utils/constants';

const config = {
    [STOCK_STATUS.IN_STOCK]: { variant: 'success', key: 'inStock' },
    [STOCK_STATUS.LOW_STOCK]: { variant: 'warning', key: 'lowStock' },
    [STOCK_STATUS.OUT_OF_STOCK]: { variant: 'danger', key: 'outOfStock' },
    [STOCK_STATUS.ON_ORDER]: { variant: 'info', key: 'onOrder' },
};

export default function StockIndicator({ status, quantity, leadTime }) {
    const { t } = useTranslation();
    const c = config[status] || config[STOCK_STATUS.IN_STOCK];

    return (
        <div className="flex items-center gap-2 flex-wrap">
            <Badge variant={c.variant} dot size="md">{t(`product.${c.key}`)}</Badge>
            {quantity != null && <span className="text-sm text-surface-500 dark:text-surface-400">({quantity})</span>}
            {status === STOCK_STATUS.OUT_OF_STOCK && leadTime && (
                <span className="text-xs text-surface-400">{t('product.leadTime')}: {leadTime} {t('product.weeks')}</span>
            )}
        </div>
    );
}
