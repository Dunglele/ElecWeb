import { useTranslation } from 'react-i18next';

export default function SpecsTable({ specs = [] }) {
    const { t } = useTranslation();
    if (!specs.length) return null;

    return (
        <div className="rounded-xl border border-surface-200 dark:border-surface-700 overflow-hidden">
            <table className="w-full text-sm">
                <thead>
                    <tr className="bg-surface-50 dark:bg-surface-800">
                        <th className="px-4 py-2.5 text-left font-medium text-surface-600 dark:text-surface-400 w-1/3">{t('product.specifications')}</th>
                        <th className="px-4 py-2.5 text-left font-medium text-surface-600 dark:text-surface-400"></th>
                    </tr>
                </thead>
                <tbody>
                    {specs.map((spec, idx) => (
                        <tr key={idx} className="border-t border-surface-100 dark:border-surface-800 hover:bg-surface-50/50 dark:hover:bg-surface-800/50 transition-colors">
                            <td className="px-4 py-2 text-surface-500 dark:text-surface-400">{spec.label}</td>
                            <td className="px-4 py-2 font-medium text-surface-900 dark:text-surface-100">{spec.value}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
