import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { LayoutGrid, List, ChevronLeft, ChevronRight } from 'lucide-react';
import clsx from 'clsx';
import ProductCard from './ProductCard';
import Select from '@/components/ui/Select';
import { Skeleton } from '@/components/ui/Spinner';
import useFilterStore from '@/stores/useFilterStore';

export default function ProductGrid({ products = [], isLoading }) {
    const { t } = useTranslation();
    const [view, setView] = useState('grid');
    const { sortBy, setSortBy, page, setPage, pageSize, totalItems } = useFilterStore();
    const totalPages = Math.ceil(totalItems / pageSize) || 1;

    const sortOptions = [
        { value: 'relevance', label: t('filter.relevance') },
        { value: 'price_asc', label: t('filter.priceLowHigh') },
        { value: 'price_desc', label: t('filter.priceHighLow') },
        { value: 'part_number', label: t('filter.partNumberAZ') },
        { value: 'newest', label: t('filter.newest') },
    ];

    return (
        <div className="space-y-4">
            {/* Toolbar */}
            <div className="flex items-center justify-between flex-wrap gap-2">
                <p className="text-sm text-surface-500 dark:text-surface-400">
                    <span className="font-semibold text-surface-900 dark:text-surface-100">{totalItems}</span> {t('filter.results')}
                </p>
                <div className="flex items-center gap-2">
                    <Select value={sortBy} onChange={(e) => setSortBy(e.target.value)} options={sortOptions} className="!py-1.5 !text-xs" />
                    <div className="flex border border-surface-200 dark:border-surface-700 rounded-lg overflow-hidden">
                        <button onClick={() => setView('grid')} className={clsx('p-1.5 transition-colors', view === 'grid' ? 'bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-400' : 'text-surface-400 hover:bg-surface-50 dark:hover:bg-surface-800')}>
                            <LayoutGrid className="w-4 h-4" />
                        </button>
                        <button onClick={() => setView('list')} className={clsx('p-1.5 transition-colors', view === 'list' ? 'bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-400' : 'text-surface-400 hover:bg-surface-50 dark:hover:bg-surface-800')}>
                            <List className="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </div>

            {/* Products */}
            {isLoading ? (
                <div className={clsx(view === 'grid' ? 'grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4' : 'space-y-3')}>
                    {Array.from({ length: 8 }).map((_, i) => (
                        <Skeleton key={i} className={view === 'grid' ? 'aspect-[3/4]' : 'h-24'} />
                    ))}
                </div>
            ) : products.length === 0 ? (
                <div className="text-center py-16">
                    <p className="text-surface-500 dark:text-surface-400">{t('common.noResults')}</p>
                </div>
            ) : (
                <div className={clsx(view === 'grid' ? 'grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4' : 'space-y-3')}>
                    {products.map((product) => (
                        <ProductCard key={product.id} product={product} view={view} />
                    ))}
                </div>
            )}

            {/* Pagination */}
            {totalPages > 1 && (
                <div className="flex items-center justify-center gap-1 pt-4">
                    <button onClick={() => setPage(Math.max(1, page - 1))} disabled={page === 1}
                        className="p-2 rounded-lg text-surface-500 hover:bg-surface-100 disabled:opacity-30 dark:hover:bg-surface-800 transition-colors">
                        <ChevronLeft className="w-4 h-4" />
                    </button>
                    {Array.from({ length: Math.min(5, totalPages) }).map((_, i) => {
                        let pageNum;
                        if (totalPages <= 5) pageNum = i + 1;
                        else if (page <= 3) pageNum = i + 1;
                        else if (page >= totalPages - 2) pageNum = totalPages - 4 + i;
                        else pageNum = page - 2 + i;
                        return (
                            <button key={pageNum} onClick={() => setPage(pageNum)}
                                className={clsx('w-9 h-9 rounded-lg text-sm font-medium transition-colors',
                                    page === pageNum ? 'bg-brand-600 text-white' : 'text-surface-600 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800')}>
                                {pageNum}
                            </button>
                        );
                    })}
                    <button onClick={() => setPage(Math.min(totalPages, page + 1))} disabled={page === totalPages}
                        className="p-2 rounded-lg text-surface-500 hover:bg-surface-100 disabled:opacity-30 dark:hover:bg-surface-800 transition-colors">
                        <ChevronRight className="w-4 h-4" />
                    </button>
                </div>
            )}
        </div>
    );
}
