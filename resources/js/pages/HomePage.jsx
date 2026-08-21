import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { ArrowRight, Cpu, Zap, RotateCcw, Minus, Search, ShieldCheck, Truck, Clock } from 'lucide-react';
import useProductStore from '@/stores/useProductStore';
import ProductCard from '@/components/product/ProductCard';
import { Skeleton } from '@/components/ui/Spinner';
import { CATEGORIES } from '@/utils/constants';

const featureIcons = {
    Cpu, Zap, RotateCcw, Minus
};

export default function HomePage() {
    const { t } = useTranslation();
    const { featuredProducts, newProducts, isLoading } = useProductStore();

    // In a real app, we would fetch these from the API on mount
    // useEffect(() => {
    //     useProductStore.getState().fetchFeaturedProducts();
    //     useProductStore.getState().fetchNewProducts();
    // }, []);

    // Mock data for display purposes
    const mockProducts = [
        { id: 1, slug: 'grm155r71c104ka88d', partNumber: 'GRM155R71C104KA88D', manufacturer: 'Murata', description: 'Capacitor Ceramic 0.1uF 16V X7R 10% 0402', price: 1500, stockStatus: 'in_stock', image: 'https://placehold.co/200x200?text=Capacitor' },
        { id: 2, slug: 'crg0402f10k', partNumber: 'CRG0402F10K', manufacturer: 'TE Connectivity', description: 'Resistor SMD 10K Ohm 1% 1/16W 0402', price: 500, stockStatus: 'in_stock', image: 'https://placehold.co/200x200?text=Resistor' },
        { id: 3, slug: 'stm32f103c8t6', partNumber: 'STM32F103C8T6', manufacturer: 'STMicroelectronics', description: 'MCU 32-bit ARM Cortex-M3 64KB Flash 48-Pin LQFP', price: 45000, stockStatus: 'low_stock', image: 'https://placehold.co/200x200?text=MCU' },
        { id: 4, slug: 'lm358', partNumber: 'LM358', manufacturer: 'Texas Instruments', description: 'Dual Operational Amplifier, 8-Pin SOIC', price: 2500, stockStatus: 'in_stock', image: 'https://placehold.co/200x200?text=OpAmp' },
    ];

    return (
        <div className="flex flex-col gap-12 pb-16">
            {/* Hero Section */}
            <section className="relative bg-surface-900 dark:bg-surface-950 text-white overflow-hidden">
                <div className="absolute inset-0 bg-gradient-to-br from-brand-900 via-surface-900 to-electric-900 opacity-50" />
                <div className="absolute inset-0" style={{ backgroundImage: 'radial-gradient(circle at 2px 2px, rgba(255,255,255,0.1) 1px, transparent 0)', backgroundSize: '32px 32px' }} />
                
                <div className="relative max-w-7xl mx-auto px-4 py-20 lg:py-32 flex flex-col items-center text-center">
                    <span className="px-4 py-1.5 rounded-full bg-white/10 backdrop-blur-md border border-white/20 text-sm font-medium mb-6 animate-fade-in">
                        {t('common.appName')} - {t('hero.title')}
                    </span>
                    <h1 className="text-4xl md:text-5xl lg:text-7xl font-bold tracking-tight mb-6 max-w-4xl">
                        {t('hero.title')}
                    </h1>
                    <p className="text-lg md:text-xl text-surface-300 max-w-2xl mb-10">
                        {t('hero.subtitle')}
                    </p>
                    <div className="w-full max-w-2xl bg-white dark:bg-surface-800 rounded-2xl p-2 flex items-center shadow-2xl animate-slide-up">
                        <Search className="w-5 h-5 text-surface-400 ml-3 shrink-0" />
                        <input 
                            type="text" 
                            placeholder={t('hero.searchPlaceholder')}
                            className="flex-1 bg-transparent border-none focus:ring-0 px-4 py-3 text-surface-900 dark:text-surface-100"
                        />
                        <button className="bg-brand-600 hover:bg-brand-700 text-white px-6 py-3 rounded-xl font-medium transition-colors whitespace-nowrap">
                            {t('common.searchShort')}
                        </button>
                    </div>
                </div>
            </section>

            {/* Features */}
            <section className="max-w-7xl mx-auto px-4 grid grid-cols-1 md:grid-cols-3 gap-6 -mt-8 relative z-10">
                {[
                    { icon: ShieldCheck, title: 'Chính hãng 100%', desc: 'Sản phẩm đầy đủ CO/CQ từ nhà sản xuất' },
                    { icon: Truck, title: 'Giao hàng toàn quốc', desc: 'Miễn phí giao hàng cho đơn từ 2.000.000đ' },
                    { icon: Clock, title: 'Hỗ trợ kỹ thuật 24/7', desc: 'Đội ngũ kỹ sư giàu kinh nghiệm tư vấn' },
                ].map((feature, idx) => (
                    <div key={idx} className="glass-card p-6 flex items-start gap-4">
                        <div className="p-3 rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-900/50 dark:text-brand-400">
                            <feature.icon className="w-6 h-6" />
                        </div>
                        <div>
                            <h3 className="font-semibold text-surface-900 dark:text-surface-100">{feature.title}</h3>
                            <p className="text-sm text-surface-500 mt-1">{feature.desc}</p>
                        </div>
                    </div>
                ))}
            </section>

            {/* Categories */}
            <section className="max-w-7xl mx-auto px-4">
                <div className="flex items-end justify-between mb-8">
                    <h2 className="text-2xl font-bold text-surface-900 dark:text-surface-100">{t('categories.featured')}</h2>
                    <Link to="/categories" className="text-brand-600 dark:text-brand-400 hover:underline flex items-center gap-1 text-sm font-medium">
                        {t('common.viewAll')} <ArrowRight className="w-4 h-4" />
                    </Link>
                </div>
                <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-5 gap-4">
                    {CATEGORIES.slice(0, 10).map((cat) => {
                        const Icon = featureIcons[cat.icon] || Cpu;
                        return (
                            <Link key={cat.slug} to={`/category/${cat.slug}`} className="glass-card p-6 flex flex-col items-center text-center group">
                                <div className="w-14 h-14 rounded-full bg-surface-100 dark:bg-surface-800 flex items-center justify-center mb-4 group-hover:bg-brand-100 dark:group-hover:bg-brand-900 transition-colors">
                                    <Icon className="w-6 h-6 text-surface-600 dark:text-surface-400 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors" />
                                </div>
                                <h3 className="text-sm font-medium text-surface-900 dark:text-surface-100 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors">
                                    {t(`categories.${cat.slug}`)}
                                </h3>
                            </Link>
                        );
                    })}
                </div>
            </section>

            {/* Featured Products */}
            <section className="max-w-7xl mx-auto px-4">
                <div className="flex items-end justify-between mb-8">
                    <h2 className="text-2xl font-bold text-surface-900 dark:text-surface-100">{t('product.featured')}</h2>
                </div>
                {isLoading ? (
                    <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                        {Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="aspect-[3/4]" />)}
                    </div>
                ) : (
                    <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                        {(featuredProducts.length > 0 ? featuredProducts : mockProducts).map((product) => (
                            <ProductCard key={product.id} product={product} />
                        ))}
                    </div>
                )}
            </section>
            
            {/* Call to action - RFQ */}
            <section className="max-w-7xl mx-auto px-4">
                <div className="rounded-3xl bg-gradient-to-r from-surface-900 to-brand-900 text-white p-8 md:p-12 flex flex-col md:flex-row items-center justify-between gap-8 relative overflow-hidden">
                    <div className="absolute top-0 right-0 w-64 h-64 bg-white/5 rounded-full blur-3xl" />
                    <div className="relative z-10 max-w-2xl">
                        <h2 className="text-3xl font-bold mb-4">Bạn cần mua số lượng lớn?</h2>
                        <p className="text-surface-300 text-lg mb-0">Gửi yêu cầu báo giá (RFQ) để nhận được mức chiết khấu tốt nhất cho dự án của bạn. Hỗ trợ import từ file BOM.</p>
                    </div>
                    <div className="relative z-10 shrink-0 w-full md:w-auto">
                        <Link to="/rfq" className="block w-full md:w-auto px-8 py-4 bg-brand-500 hover:bg-brand-400 text-white rounded-xl font-bold text-center transition-colors shadow-lg shadow-brand-500/20">
                            {t('rfq.submit')}
                        </Link>
                    </div>
                </div>
            </section>
        </div>
    );
}
