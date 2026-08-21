import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { CreditCard, Banknote, Truck } from 'lucide-react';
import clsx from 'clsx';
import useCartStore from '@/stores/useCartStore';
import useUIStore from '@/stores/useUIStore';
import Input from '@/components/ui/Input';
import Button from '@/components/ui/Button';
import CartSummary from '@/components/cart/CartSummary';

export default function CheckoutPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { items, clearCart } = useCartStore();
    const { addToast } = useUIStore();
    const [paymentMethod, setPaymentMethod] = useState('cod');
    
    const { register, handleSubmit, formState: { errors, isSubmitting } } = useForm();

    // Redirect if cart empty
    if (items.length === 0) {
        navigate('/cart');
        return null;
    }

    const onSubmit = async (data) => {
        // Mock order submission
        return new Promise((resolve) => {
            setTimeout(() => {
                clearCart();
                addToast({ type: 'success', message: 'Đặt hàng thành công!' });
                navigate('/orders');
                resolve();
            }, 1500);
        });
    };

    return (
        <div className="max-w-7xl mx-auto px-4 py-8">
            <h1 className="text-3xl font-bold text-surface-900 dark:text-surface-100 mb-8">{t('checkout.title')}</h1>
            
            <form onSubmit={handleSubmit(onSubmit)} className="grid grid-cols-1 lg:grid-cols-12 gap-8">
                <div className="lg:col-span-7 xl:col-span-8 space-y-6">
                    {/* Shipping Info */}
                    <div className="glass-card p-6">
                        <h2 className="text-lg font-semibold text-surface-900 dark:text-surface-100 mb-4">{t('checkout.shippingInfo')}</h2>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <Input label={t('checkout.fullName')} {...register('fullName', { required: true })} error={errors.fullName?.message} />
                            <Input label={t('checkout.phone')} {...register('phone', { required: true })} error={errors.phone?.message} />
                            <Input label={t('checkout.email')} type="email" {...register('email', { required: true })} className="sm:col-span-2" />
                            <Input label={t('checkout.address')} {...register('address', { required: true })} className="sm:col-span-2" />
                            <Input label={t('checkout.city')} {...register('city', { required: true })} />
                            <Input label={t('checkout.district')} {...register('district', { required: true })} />
                            <Input label={t('checkout.companyName')} {...register('company')} className="sm:col-span-2" />
                            <Input label={t('checkout.taxCode')} {...register('taxCode')} className="sm:col-span-2" />
                            <div className="sm:col-span-2 space-y-1.5">
                                <label className="block text-sm font-medium text-surface-700 dark:text-surface-300">{t('checkout.notes')}</label>
                                <textarea {...register('notes')} rows={3} className="w-full rounded-xl border border-surface-300 bg-white px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 dark:bg-surface-800 dark:border-surface-600 dark:text-surface-100" />
                            </div>
                        </div>
                    </div>

                    {/* Payment Method */}
                    <div className="glass-card p-6">
                        <h2 className="text-lg font-semibold text-surface-900 dark:text-surface-100 mb-4">{t('checkout.paymentMethod')}</h2>
                        <div className="space-y-3">
                            <label className={clsx('flex items-center gap-3 p-4 rounded-xl border cursor-pointer transition-colors', paymentMethod === 'cod' ? 'border-brand-500 bg-brand-50 dark:bg-brand-900/20' : 'border-surface-200 dark:border-surface-700')}>
                                <input type="radio" name="payment" value="cod" checked={paymentMethod === 'cod'} onChange={() => setPaymentMethod('cod')} className="w-4 h-4 text-brand-600 focus:ring-brand-500" />
                                <Truck className="w-5 h-5 text-surface-500" />
                                <div>
                                    <p className="font-medium text-surface-900 dark:text-surface-100">{t('checkout.cod')}</p>
                                    <p className="text-sm text-surface-500">Thanh toán tiền mặt khi nhận hàng</p>
                                </div>
                            </label>
                            
                            <label className={clsx('flex items-center gap-3 p-4 rounded-xl border cursor-pointer transition-colors', paymentMethod === 'transfer' ? 'border-brand-500 bg-brand-50 dark:bg-brand-900/20' : 'border-surface-200 dark:border-surface-700')}>
                                <input type="radio" name="payment" value="transfer" checked={paymentMethod === 'transfer'} onChange={() => setPaymentMethod('transfer')} className="w-4 h-4 text-brand-600 focus:ring-brand-500" />
                                <Banknote className="w-5 h-5 text-surface-500" />
                                <div>
                                    <p className="font-medium text-surface-900 dark:text-surface-100">{t('checkout.bankTransfer')}</p>
                                    <p className="text-sm text-surface-500">Chuyển khoản trực tiếp qua ngân hàng</p>
                                </div>
                            </label>
                            
                            <label className={clsx('flex items-center gap-3 p-4 rounded-xl border cursor-pointer transition-colors opacity-50', paymentMethod === 'card' ? 'border-brand-500 bg-brand-50 dark:bg-brand-900/20' : 'border-surface-200 dark:border-surface-700')}>
                                <input type="radio" name="payment" value="card" disabled className="w-4 h-4 text-brand-600 focus:ring-brand-500" />
                                <CreditCard className="w-5 h-5 text-surface-500" />
                                <div>
                                    <p className="font-medium text-surface-900 dark:text-surface-100">{t('checkout.creditCard')} (Sắp có)</p>
                                    <p className="text-sm text-surface-500">Thanh toán qua cổng VNPay/Stripe</p>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
                
                <div className="lg:col-span-5 xl:col-span-4">
                    <div className="sticky top-24 space-y-4">
                        <CartSummary />
                        <Button type="submit" variant="primary" size="xl" className="w-full" isLoading={isSubmitting}>
                            {t('checkout.placeOrder')}
                        </Button>
                    </div>
                </div>
            </form>
        </div>
    );
}
