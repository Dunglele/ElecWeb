import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { ShoppingCart, FileText } from 'lucide-react';
import clsx from 'clsx';
import Badge from '@/components/ui/Badge';
import useCartStore from '@/stores/useCartStore';
import useUIStore from '@/stores/useUIStore';
import { formatPrice, truncate } from '@/utils/formatters';
import { STOCK_STATUS } from '@/utils/constants';

const stockConfig = {
    [STOCK_STATUS.IN_STOCK]: { variant: 'success', dot: true },
    [STOCK_STATUS.LOW_STOCK]: { variant: 'warning', dot: true },
    [STOCK_STATUS.OUT_OF_STOCK]: { variant: 'danger', dot: true },
    [STOCK_STATUS.ON_ORDER]: { variant: 'info', dot: true },
};

export default function ProductCard({ product, view = 'grid' }) {
    const { t } = useTranslation();
    const addItem = useCartStore((s) => s.addItem);
    const addToast = useUIStore((s) => s.addToast);

    const handleAddToCart = (e) => {
        e.preventDefault();
        e.stopPropagation();
        addItem(product, product.minOrder || 1);
        addToast({ type: 'success', message: t('product.addedToCart') });
    };

    const stock = stockConfig[product.stockStatus] || stockConfig[STOCK_STATUS.IN_STOCK];
    const stockLabel = t(`product.${product.stockStatus === STOCK_STATUS.IN_STOCK ? 'inStock' : product.stockStatus === STOCK_STATUS.LOW_STOCK ? 'lowStock' : product.stockStatus === STOCK_STATUS.OUT_OF_STOCK ? 'outOfStock' : 'onOrder'}`);

    if (view === 'list') {
        return (
            <Link to={`/product/${product.slug}`} className="glass-card flex gap-4 p-4 group">
                <div className="w-20 h-20 shrink-0 rounded-lg bg-surface-100 dark:bg-surface-700 flex items-center justify-center overflow-hidden">
                    {product.image ? (
                        <img src={product.image} alt={product.partNumber} className="w-full h-full object-contain p-2" />
                    ) : (
                        <FileText className="w-8 h-8 text-surface-300" />
                    )}
                </div>
                <div className="flex-1 min-w-0">
                    <div className="flex items-start justify-between gap-2">
                        <div>
                            <h3 className="text-sm font-semibold text-surface-900 dark:text-surface-100 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors">{product.partNumber}</h3>
                            <p className="text-xs text-surface-500">{product.manufacturer}</p>
                        </div>
                        <Badge variant={stock.variant} dot={stock.dot} size="sm">{stockLabel}</Badge>
                    </div>
                    <p className="text-xs text-surface-500 mt-1">{truncate(product.description, 80)}</p>
                    <div className="flex items-center justify-between mt-2">
                        <span className="text-sm font-bold text-brand-600 dark:text-brand-400">{formatPrice(product.price)}</span>
                        <button onClick={handleAddToCart} className="p-1.5 rounded-lg bg-brand-50 text-brand-600 hover:bg-brand-100 dark:bg-brand-950 dark:text-brand-400 dark:hover:bg-brand-900 transition-colors">
                            <ShoppingCart className="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </Link>
        );
    }

    return (
        <Link to={`/product/${product.slug}`} className="glass-card p-4 group flex flex-col">
            <div className="relative aspect-square rounded-xl bg-surface-50 dark:bg-surface-800 flex items-center justify-center overflow-hidden mb-3">
                {product.image ? (
                    <img src={product.image} alt={product.partNumber} className="w-full h-full object-contain p-4 group-hover:scale-105 transition-transform duration-300" />
                ) : (
                    <FileText className="w-12 h-12 text-surface-300 dark:text-surface-600" />
                )}
                <div className="absolute top-2 right-2">
                    <Badge variant={stock.variant} dot={stock.dot} size="sm">{stockLabel}</Badge>
                </div>
            </div>
            <div className="flex-1 flex flex-col">
                <p className="text-xs text-surface-500 dark:text-surface-400">{product.manufacturer}</p>
                <h3 className="text-sm font-semibold text-surface-900 dark:text-surface-100 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors mt-0.5">{product.partNumber}</h3>
                <p className="text-xs text-surface-500 mt-1 line-clamp-2">{product.description}</p>
                {product.priceBreaks && product.priceBreaks.length > 0 && (
                    <p className="text-[10px] text-surface-400 mt-1">{product.priceBreaks.length} {t('product.priceBreaks').toLowerCase()}</p>
                )}
                <div className="flex items-center justify-between mt-auto pt-3">
                    <span className="text-base font-bold text-brand-600 dark:text-brand-400">{formatPrice(product.price)}</span>
                    <button onClick={handleAddToCart} className="p-2 rounded-xl bg-brand-600 text-white hover:bg-brand-700 active:scale-95 shadow-sm shadow-brand-600/20 transition-all duration-200">
                        <ShoppingCart className="w-4 h-4" />
                    </button>
                </div>
            </div>
        </Link>
    );
}
