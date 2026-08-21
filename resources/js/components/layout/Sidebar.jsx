import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import clsx from 'clsx';

export default function Sidebar({ currentCategory }) {
    const { t } = useTranslation();
    const categories = ['capacitors','resistors','inductors','semiconductors','connectors','ics','sensors','displays','powerSupplies','pcb'];

    return (
        <aside className="w-56 shrink-0 hidden lg:block">
            <div className="sticky top-32 space-y-1">
                <h3 className="text-xs font-semibold text-surface-400 uppercase tracking-wider px-3 mb-2">{t('categories.title')}</h3>
                {categories.map((cat) => (
                    <Link key={cat} to={`/category/${cat}`}
                        className={clsx('block px-3 py-2 rounded-lg text-sm transition-colors',
                            currentCategory === cat
                                ? 'bg-brand-50 text-brand-700 font-medium dark:bg-brand-950 dark:text-brand-400'
                                : 'text-surface-600 hover:bg-surface-50 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-200'
                        )}>
                        {t(`categories.${cat}`)}
                    </Link>
                ))}
            </div>
        </aside>
    );
}
