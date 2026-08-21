import { useTranslation } from 'react-i18next';
import Breadcrumb from '@/components/layout/Breadcrumb';
import RFQForm from '@/components/rfq/RFQForm';
import useUIStore from '@/stores/useUIStore';
import { useNavigate } from 'react-router-dom';

export default function RFQPage() {
    const { t } = useTranslation();
    const addToast = useUIStore(s => s.addToast);
    const navigate = useNavigate();

    const handleSubmit = async (data) => {
        // Mock API call
        console.log('RFQ Data:', data);
        return new Promise((resolve) => {
            setTimeout(() => {
                addToast({ type: 'success', title: t('rfq.submitted'), message: 'Chúng tôi sẽ liên hệ lại trong vòng 24h.' });
                navigate('/');
                resolve();
            }, 1000);
        });
    };

    return (
        <div className="max-w-4xl mx-auto px-4 py-8">
            <Breadcrumb items={[{ label: t('nav.rfq') }]} />
            
            <div className="mb-8">
                <h1 className="text-3xl font-bold text-surface-900 dark:text-surface-100">{t('rfq.title')}</h1>
                <p className="text-surface-500 mt-2">{t('rfq.subtitle')}</p>
            </div>
            
            <div className="glass-card p-6 md:p-8">
                <RFQForm onSubmit={handleSubmit} />
            </div>
        </div>
    );
}
