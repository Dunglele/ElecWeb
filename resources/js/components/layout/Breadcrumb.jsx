import { Link, useLocation } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { ChevronRight, Home } from 'lucide-react';

/**
 * Dynamic breadcrumb component
 * @param {{ items?: Array<{ label: string, href?: string }> }} props
 */
export default function Breadcrumb({ items = [] }) {
    const { t } = useTranslation();

    return (
        <nav aria-label="Breadcrumb" className="py-3">
            <ol className="flex items-center gap-1.5 text-sm flex-wrap">
                <li>
                    <Link
                        to="/"
                        className="flex items-center gap-1 text-surface-500 hover:text-brand-600 dark:text-surface-400 dark:hover:text-brand-400 transition-colors"
                    >
                        <Home className="w-3.5 h-3.5" />
                        <span>{t('nav.home')}</span>
                    </Link>
                </li>
                {items.map((item, index) => (
                    <li key={index} className="flex items-center gap-1.5">
                        <ChevronRight className="w-3.5 h-3.5 text-surface-400" />
                        {item.href && index < items.length - 1 ? (
                            <Link
                                to={item.href}
                                className="text-surface-500 hover:text-brand-600 dark:text-surface-400 dark:hover:text-brand-400 transition-colors"
                            >
                                {item.label}
                            </Link>
                        ) : (
                            <span className="text-surface-900 dark:text-surface-200 font-medium">
                                {item.label}
                            </span>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
