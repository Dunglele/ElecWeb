import { useTranslation } from 'react-i18next';
import { Package, ExternalLink } from 'lucide-react';
import Badge from '@/components/ui/Badge';
import { formatPrice, formatDate } from '@/utils/formatters';

export default function OrdersPage() {
    const { t } = useTranslation();

    // Mock orders
    const orders = [
        { id: 'ORD-2026-001', date: '2026-08-20T10:00:00Z', status: 'processing', total: 4500000, items: 3 },
        { id: 'ORD-2026-002', date: '2026-08-15T14:30:00Z', status: 'delivered', total: 1250000, items: 1 },
        { id: 'ORD-2026-003', date: '2026-08-01T09:15:00Z', status: 'cancelled', total: 8500000, items: 12 },
    ];

    const getStatusVariant = (status) => {
        switch(status) {
            case 'delivered': return 'success';
            case 'processing': return 'info';
            case 'cancelled': return 'danger';
            default: return 'neutral';
        }
    };

    return (
        <div className="max-w-5xl mx-auto px-4 py-8">
            <h1 className="text-3xl font-bold text-surface-900 dark:text-surface-100 mb-8">{t('nav.orders')}</h1>
            
            <div className="glass-card overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-surface-50 dark:bg-surface-800 text-surface-600 dark:text-surface-400">
                            <tr>
                                <th className="px-6 py-4 font-medium">{t('order.orderNumber')}</th>
                                <th className="px-6 py-4 font-medium">{t('order.date')}</th>
                                <th className="px-6 py-4 font-medium">{t('order.status')}</th>
                                <th className="px-6 py-4 font-medium text-right">{t('order.total')}</th>
                                <th className="px-6 py-4 font-medium text-right"></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-surface-200 dark:divide-surface-700">
                            {orders.map((order) => (
                                <tr key={order.id} className="hover:bg-surface-50/50 dark:hover:bg-surface-800/50 transition-colors">
                                    <td className="px-6 py-4 font-medium text-surface-900 dark:text-surface-100 flex items-center gap-2">
                                        <Package className="w-4 h-4 text-surface-400" />
                                        {order.id}
                                    </td>
                                    <td className="px-6 py-4 text-surface-600 dark:text-surface-400">{formatDate(order.date)}</td>
                                    <td className="px-6 py-4">
                                        <Badge variant={getStatusVariant(order.status)}>{t(`order.${order.status}`)}</Badge>
                                    </td>
                                    <td className="px-6 py-4 font-semibold text-right text-surface-900 dark:text-surface-100">
                                        {formatPrice(order.total)}
                                        <div className="text-xs text-surface-500 font-normal">{order.items} {t('cart.items')}</div>
                                    </td>
                                    <td className="px-6 py-4 text-right">
                                        <button className="text-brand-600 hover:text-brand-700 dark:text-brand-400 font-medium inline-flex items-center gap-1">
                                            {t('order.details')} <ExternalLink className="w-3.5 h-3.5" />
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
