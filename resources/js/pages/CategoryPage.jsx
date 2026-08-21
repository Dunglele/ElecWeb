import { useEffect } from 'react';
import { useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import Breadcrumb from '@/components/layout/Breadcrumb';
import Sidebar from '@/components/layout/Sidebar';
import FilterPanel from '@/components/product/FilterPanel';
import ProductGrid from '@/components/product/ProductGrid';
import useProducts from '@/hooks/useProducts';
import useFilterStore from '@/stores/useFilterStore';

export default function CategoryPage() {
    const { slug } = useParams();
    const { t } = useTranslation();
    const { setAvailableFilters, clearFilters } = useFilterStore();
    const { products, isLoading } = useProducts(slug);

    // Reset filters when category changes
    useEffect(() => {
        clearFilters();
        // In a real app, we would fetch filter options for this specific category
        // productService.getFilterOptions(slug).then(setAvailableFilters);
        
        // Mock filter options based on category
        const mockFilters = [
            { key: 'manufacturer', label: 'Nhà sản xuất', type: 'checkbox', values: [
                { value: 'Murata', label: 'Murata', count: 120 },
                { value: 'Samsung', label: 'Samsung', count: 85 },
                { value: 'Yageo', label: 'Yageo', count: 64 },
                { value: 'TDK', label: 'TDK', count: 42 },
            ]},
            { key: 'package', label: 'Package / Case', type: 'checkbox', values: [
                { value: '0201', label: '0201 (0603 Metric)', count: 45 },
                { value: '0402', label: '0402 (1005 Metric)', count: 180 },
                { value: '0603', label: '0603 (1608 Metric)', count: 210 },
                { value: '0805', label: '0805 (2012 Metric)', count: 150 },
            ]},
            { key: 'voltage', label: 'Voltage Rating', type: 'checkbox', values: [
                { value: '6.3V', label: '6.3V', count: 32 },
                { value: '10V', label: '10V', count: 54 },
                { value: '16V', label: '16V', count: 120 },
                { value: '25V', label: '25V', count: 86 },
                { value: '50V', label: '50V', count: 200 },
            ]},
        ];
        
        // Mock products if empty
        const defaultProducts = products.length ? products : Array.from({ length: 12 }).map((_, i) => ({
            id: i, slug: `prod-${i}`, partNumber: `PART-${slug.toUpperCase()}-${1000+i}`, 
            manufacturer: 'Generic', description: 'Sample component description goes here', 
            price: 1500 * (i+1), stockStatus: i % 3 === 0 ? 'out_of_stock' : 'in_stock'
        }));
        
        useFilterStore.setState({ totalItems: defaultProducts.length });

    }, [slug, clearFilters]);

    // Mock filters for rendering
    const mockFilters = [
            { key: 'manufacturer', label: 'Nhà sản xuất', type: 'checkbox', values: [
                { value: 'Murata', label: 'Murata', count: 120 },
                { value: 'Samsung', label: 'Samsung', count: 85 },
                { value: 'Yageo', label: 'Yageo', count: 64 },
                { value: 'TDK', label: 'TDK', count: 42 },
            ]},
            { key: 'package', label: 'Package / Case', type: 'checkbox', values: [
                { value: '0201', label: '0201 (0603 Metric)', count: 45 },
                { value: '0402', label: '0402 (1005 Metric)', count: 180 },
                { value: '0603', label: '0603 (1608 Metric)', count: 210 },
                { value: '0805', label: '0805 (2012 Metric)', count: 150 },
            ]},
            { key: 'voltage', label: 'Voltage Rating', type: 'checkbox', values: [
                { value: '6.3V', label: '6.3V', count: 32 },
                { value: '10V', label: '10V', count: 54 },
                { value: '16V', label: '16V', count: 120 },
                { value: '25V', label: '25V', count: 86 },
                { value: '50V', label: '50V', count: 200 },
            ]},
        ];

    const categoryName = t(`categories.${slug}`, { defaultValue: slug });

    return (
        <div className="max-w-7xl mx-auto px-4 py-4 lg:py-8">
            <Breadcrumb items={[
                { label: t('categories.title'), href: '/categories' },
                { label: categoryName }
            ]} />
            
            <div className="flex gap-8 mt-4">
                {/* Left Sidebar (Categories) */}
                <Sidebar currentCategory={slug} />
                
                <div className="flex-1 min-w-0">
                    <div className="mb-6 pb-6 border-b border-surface-200 dark:border-surface-700">
                        <h1 className="text-3xl font-bold text-surface-900 dark:text-surface-100">{categoryName}</h1>
                        <p className="text-surface-500 mt-2">Duyệt qua hàng ngàn sản phẩm trong danh mục {categoryName.toLowerCase()} từ các thương hiệu hàng đầu.</p>
                    </div>
                    
                    <div className="flex flex-col lg:flex-row gap-6">
                        {/* Filters (Desktop) */}
                        <div className="w-full lg:w-64 shrink-0 hidden lg:block">
                            <FilterPanel filterOptions={mockFilters} />
                        </div>
                        
                        {/* Products */}
                        <div className="flex-1 min-w-0">
                            {/* In a real app, products would come from the hook */}
                            <ProductGrid 
                                products={products.length ? products : Array.from({ length: 12 }).map((_, i) => ({
                                    id: i, slug: `prod-${i}`, partNumber: `PART-${slug.toUpperCase()}-${1000+i}`, 
                                    manufacturer: 'Generic', description: 'Sample component description goes here', 
                                    price: 1500 * (i+1), stockStatus: i % 3 === 0 ? 'out_of_stock' : 'in_stock'
                                }))} 
                                isLoading={isLoading} 
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
