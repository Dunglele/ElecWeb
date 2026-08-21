import { useEffect, useState } from 'react';
import { useParams, Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { ShoppingCart, FileText, Check, ShieldCheck, Truck, Package } from 'lucide-react';
import Breadcrumb from '@/components/layout/Breadcrumb';
import Button from '@/components/ui/Button';
import { PageSpinner } from '@/components/ui/Spinner';
import StockIndicator from '@/components/product/StockIndicator';
import PriceBreaks from '@/components/product/PriceBreaks';
import SpecsTable from '@/components/product/SpecsTable';
import DatasheetViewer from '@/components/product/DatasheetViewer';
import useCartStore from '@/stores/useCartStore';
import useUIStore from '@/stores/useUIStore';
import { formatPrice } from '@/utils/formatters';

export default function ProductPage() {
    const { slug } = useParams();
    const { t } = useTranslation();
    const [product, setProduct] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [quantity, setQuantity] = useState(1);
    const [activeTab, setActiveTab] = useState('specs');
    
    const addItem = useCartStore(s => s.addItem);
    const addToast = useUIStore(s => s.addToast);

    useEffect(() => {
        // Mock API call
        setIsLoading(true);
        setTimeout(() => {
            setProduct({
                id: 'prod-1',
                slug,
                partNumber: 'GRM155R71C104KA88D',
                manufacturer: 'Murata Electronics',
                description: 'Capacitor Ceramic 0.1uF 16V X7R 10% 0402 (1005 Metric) SMD',
                price: 1500,
                stockStatus: 'in_stock',
                stockQuantity: 45000,
                minOrder: 10,
                image: 'https://placehold.co/400x400?text=GRM155R7',
                category: { slug: 'capacitors', name: 'Capacitors' },
                priceBreaks: [
                    { minQty: 10, unitPrice: 1500 },
                    { minQty: 100, unitPrice: 1200 },
                    { minQty: 1000, unitPrice: 950 },
                    { minQty: 10000, unitPrice: 820 },
                ],
                specs: [
                    { label: 'Capacitance', value: '0.1 µF' },
                    { label: 'Tolerance', value: '±10%' },
                    { label: 'Voltage - Rated', value: '16V' },
                    { label: 'Temperature Coefficient', value: 'X7R' },
                    { label: 'Operating Temperature', value: '-55°C ~ 125°C' },
                    { label: 'Package / Case', value: '0402 (1005 Metric)' },
                    { label: 'Mounting Type', value: 'Surface Mount, MLCC' },
                ],
                datasheetUrl: 'https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf' // Sample PDF
            });
            setQuantity(10); // set to minOrder
            setIsLoading(false);
        }, 500);
    }, [slug]);

    if (isLoading) return <PageSpinner />;
    if (!product) return <div>Product not found</div>;

    const handleAddToCart = () => {
        addItem(product, parseInt(quantity, 10));
        addToast({ type: 'success', message: t('product.addedToCart') });
    };

    return (
        <div className="max-w-7xl mx-auto px-4 py-4 lg:py-8">
            <Breadcrumb items={[
                { label: t('categories.title'), href: '/categories' },
                { label: product.category.name, href: `/category/${product.category.slug}` },
                { label: product.partNumber }
            ]} />

            <div className="mt-6 bg-white dark:bg-surface-900 rounded-2xl shadow-sm border border-surface-200 dark:border-surface-700 overflow-hidden">
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-0">
                    
                    {/* Product Image */}
                    <div className="lg:col-span-2 p-8 border-b md:border-b-0 md:border-r border-surface-200 dark:border-surface-700 flex items-center justify-center bg-surface-50 dark:bg-surface-800/50">
                        {product.image ? (
                            <img src={product.image} alt={product.partNumber} className="w-full max-w-sm h-auto object-contain" />
                        ) : (
                            <FileText className="w-24 h-24 text-surface-300" />
                        )}
                    </div>

                    {/* Product Info */}
                    <div className="lg:col-span-3 p-6 lg:p-8 flex flex-col">
                        <div className="mb-6">
                            <p className="text-sm font-medium text-brand-600 dark:text-brand-400 mb-1">{product.manufacturer}</p>
                            <h1 className="text-2xl md:text-3xl font-bold text-surface-900 dark:text-surface-100">{product.partNumber}</h1>
                            <p className="text-surface-600 dark:text-surface-400 mt-2 text-sm md:text-base leading-relaxed">{product.description}</p>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-8">
                            <div className="space-y-4">
                                <div>
                                    <span className="text-xs text-surface-500 block mb-1">Trạng thái</span>
                                    <StockIndicator status={product.stockStatus} quantity={product.stockQuantity} />
                                </div>
                                <div>
                                    <span className="text-xs text-surface-500 block mb-1">Giá tham khảo</span>
                                    <span className="text-3xl font-bold text-surface-900 dark:text-surface-100">{formatPrice(product.price)}</span>
                                </div>
                            </div>
                            
                            <div className="bg-surface-50 dark:bg-surface-800 rounded-xl p-4 space-y-3 text-sm">
                                <div className="flex items-center gap-2 text-surface-700 dark:text-surface-300">
                                    <ShieldCheck className="w-4 h-4 text-success-500" />
                                    <span>Hàng chính hãng 100%</span>
                                </div>
                                <div className="flex items-center gap-2 text-surface-700 dark:text-surface-300">
                                    <Truck className="w-4 h-4 text-brand-500" />
                                    <span>Giao hàng toàn quốc</span>
                                </div>
                                <div className="flex items-center gap-2 text-surface-700 dark:text-surface-300">
                                    <Package className="w-4 h-4 text-warning-500" />
                                    <span>Đóng gói tiêu chuẩn ESD</span>
                                </div>
                            </div>
                        </div>

                        {/* Actions */}
                        <div className="mt-auto pt-6 border-t border-surface-200 dark:border-surface-700">
                            <div className="flex flex-col sm:flex-row gap-4 items-end sm:items-center">
                                <div className="w-full sm:w-32">
                                    <label className="text-xs text-surface-500 block mb-1">{t('product.quantity')} (Min: {product.minOrder})</label>
                                    <input 
                                        type="number" 
                                        min={product.minOrder || 1} 
                                        value={quantity} 
                                        onChange={(e) => setQuantity(e.target.value)}
                                        className="w-full px-3 py-2.5 rounded-xl border border-surface-300 dark:border-surface-600 bg-white dark:bg-surface-800 text-surface-900 dark:text-surface-100 focus:ring-2 focus:ring-brand-500"
                                    />
                                </div>
                                <Button size="xl" className="w-full sm:flex-1" icon={ShoppingCart} onClick={handleAddToCart}>
                                    {t('product.addToCart')}
                                </Button>
                                <Link to="/rfq" className="w-full sm:w-auto">
                                    <Button variant="outline" size="xl" className="w-full">{t('product.requestQuote')}</Button>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Tabs content */}
            <div className="mt-8">
                <div className="flex border-b border-surface-200 dark:border-surface-700 overflow-x-auto">
                    {[
                        { id: 'specs', label: t('product.specifications') },
                        { id: 'pricing', label: t('product.priceBreaks') },
                        { id: 'datasheet', label: t('product.datasheet') },
                    ].map(tab => (
                        <button
                            key={tab.id}
                            onClick={() => setActiveTab(tab.id)}
                            className={`px-6 py-3 text-sm font-medium whitespace-nowrap border-b-2 transition-colors ${
                                activeTab === tab.id 
                                    ? 'border-brand-600 text-brand-600 dark:border-brand-400 dark:text-brand-400' 
                                    : 'border-transparent text-surface-500 hover:text-surface-700 dark:text-surface-400 dark:hover:text-surface-300'
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                <div className="py-6">
                    {activeTab === 'specs' && (
                        <div className="max-w-3xl">
                            <SpecsTable specs={product.specs} />
                        </div>
                    )}
                    {activeTab === 'pricing' && (
                        <div className="max-w-2xl">
                            <PriceBreaks priceBreaks={product.priceBreaks} currentQty={quantity} />
                        </div>
                    )}
                    {activeTab === 'datasheet' && (
                        <div className="max-w-4xl bg-surface-50 dark:bg-surface-800 rounded-2xl border border-surface-200 dark:border-surface-700">
                            <DatasheetViewer url={product.datasheetUrl} partNumber={product.partNumber} />
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
