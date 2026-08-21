import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useForm } from 'react-hook-form';
import { Plus, Trash2, Upload, Send } from 'lucide-react';
import Button from '@/components/ui/Button';
import Input from '@/components/ui/Input';

export default function RFQForm({ onSubmit }) {
    const { t } = useTranslation();
    const { register, handleSubmit, formState: { errors, isSubmitting } } = useForm();
    const [items, setItems] = useState([{ partNumber: '', quantity: '', targetPrice: '', notes: '' }]);

    const addItem = () => setItems([...items, { partNumber: '', quantity: '', targetPrice: '', notes: '' }]);
    const removeItem = (idx) => items.length > 1 && setItems(items.filter((_, i) => i !== idx));
    const updateItem = (idx, field, value) => setItems(items.map((item, i) => i === idx ? { ...item, [field]: value } : item));

    const handleFormSubmit = (contactData) => {
        onSubmit?.({ items, contact: contactData });
    };

    return (
        <form onSubmit={handleSubmit(handleFormSubmit)} className="space-y-8">
            {/* RFQ Items */}
            <div className="space-y-3">
                <h3 className="font-semibold text-surface-900 dark:text-surface-100">{t('rfq.title')}</h3>
                {items.map((item, idx) => (
                    <div key={idx} className="grid grid-cols-12 gap-2 items-end p-3 rounded-xl bg-surface-50 dark:bg-surface-800/50">
                        <div className="col-span-4">
                            <label className="text-xs text-surface-500 mb-1 block">{t('rfq.partNumber')}</label>
                            <input value={item.partNumber} onChange={(e) => updateItem(idx, 'partNumber', e.target.value)} placeholder="e.g. GRM155R71C104KA88D"
                                className="w-full px-3 py-2 text-sm rounded-lg border border-surface-300 dark:border-surface-600 dark:bg-surface-800 dark:text-surface-100 focus:ring-brand-500 focus:border-brand-500" />
                        </div>
                        <div className="col-span-2">
                            <label className="text-xs text-surface-500 mb-1 block">{t('rfq.quantity')}</label>
                            <input type="number" value={item.quantity} onChange={(e) => updateItem(idx, 'quantity', e.target.value)} placeholder="1000"
                                className="w-full px-3 py-2 text-sm rounded-lg border border-surface-300 dark:border-surface-600 dark:bg-surface-800 dark:text-surface-100 focus:ring-brand-500 focus:border-brand-500" />
                        </div>
                        <div className="col-span-2">
                            <label className="text-xs text-surface-500 mb-1 block">{t('rfq.targetPrice')}</label>
                            <input type="number" value={item.targetPrice} onChange={(e) => updateItem(idx, 'targetPrice', e.target.value)} placeholder="₫"
                                className="w-full px-3 py-2 text-sm rounded-lg border border-surface-300 dark:border-surface-600 dark:bg-surface-800 dark:text-surface-100 focus:ring-brand-500 focus:border-brand-500" />
                        </div>
                        <div className="col-span-3">
                            <label className="text-xs text-surface-500 mb-1 block">{t('rfq.notes')}</label>
                            <input value={item.notes} onChange={(e) => updateItem(idx, 'notes', e.target.value)}
                                className="w-full px-3 py-2 text-sm rounded-lg border border-surface-300 dark:border-surface-600 dark:bg-surface-800 dark:text-surface-100 focus:ring-brand-500 focus:border-brand-500" />
                        </div>
                        <div className="col-span-1 flex justify-end">
                            <button type="button" onClick={() => removeItem(idx)} disabled={items.length === 1}
                                className="p-2 rounded-lg text-surface-400 hover:text-danger-500 disabled:opacity-30 transition-colors"><Trash2 className="w-4 h-4" /></button>
                        </div>
                    </div>
                ))}
                <Button type="button" variant="outline" size="sm" icon={Plus} onClick={addItem}>{t('rfq.addItem')}</Button>
            </div>

            {/* BOM Upload */}
            <div className="border-2 border-dashed border-surface-300 dark:border-surface-600 rounded-xl p-6 text-center">
                <Upload className="w-8 h-8 text-surface-400 mx-auto mb-2" />
                <p className="text-sm text-surface-500">{t('rfq.uploadBOMDesc')}</p>
            </div>

            {/* Contact Info */}
            <div className="space-y-4">
                <h3 className="font-semibold text-surface-900 dark:text-surface-100">{t('rfq.contactInfo')}</h3>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <Input label={t('checkout.fullName')} {...register('name', { required: true })} error={errors.name?.message} />
                    <Input label={t('checkout.email')} type="email" {...register('email', { required: true })} error={errors.email?.message} />
                    <Input label={t('checkout.phone')} {...register('phone')} />
                    <Input label={t('checkout.companyName')} {...register('company')} />
                </div>
            </div>

            <Button type="submit" variant="primary" size="lg" icon={Send} isLoading={isSubmitting} className="w-full">{t('rfq.submit')}</Button>
        </form>
    );
}
