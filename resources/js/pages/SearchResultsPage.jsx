import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router-dom';
import Breadcrumb from '@/components/layout/Breadcrumb';
import ProductGrid from '@/components/product/ProductGrid';
import useProducts from '@/hooks/useProducts';

export default function SearchResultsPage() {
    const [searchParams] = useSearchParams();
    const query = searchParams.get('q') || '';
    const { t } = useTranslation();
    
    // Pass query to custom hook. 
    // In a real app, useProducts might need adjustment to handle global search vs category search.
    const { products, isLoading } = useProducts(null, query);

    // Mock products for UI
    const defaultProducts = products.length ? products : Array.from({ length: 8 }).map((_, i) => ({
        id: i, slug: `prod-${i}`, partNumber: `SEARCH-RES-${1000+i}`, 
        manufacturer: 'Generic', description: `Results for ${query}`, 
        price: 1500 * (i+1), stockStatus: 'in_stock'
    }));

    return (
        <div className="max-w-7xl mx-auto px-4 py-4 lg:py-8">
            <Breadcrumb items={[{ label: t('common.search') }, { label: query }]} />
            
            <div className="mb-6 pb-6 border-b border-surface-200 dark:border-surface-700">
                <h1 className="text-3xl font-bold text-surface-900 dark:text-surface-100">
                    {t('filter.results')} cho "{query}"
                </h1>
            </div>
            
            <div className="flex-1 min-w-0">
                <ProductGrid 
                    products={query ? defaultProducts : []} 
                    isLoading={isLoading && !!query} 
                />
            </div>
        </div>
    );
}
