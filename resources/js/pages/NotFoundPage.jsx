import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Home } from 'lucide-react';
import Button from '@/components/ui/Button';

export default function NotFoundPage() {
    const { t } = useTranslation();

    return (
        <div className="min-h-[60vh] flex flex-col items-center justify-center px-4 text-center">
            <h1 className="text-7xl font-bold gradient-text mb-4">404</h1>
            <h2 className="text-2xl font-bold text-surface-900 dark:text-surface-100 mb-2">
                {t('errors.notFound')}
            </h2>
            <p className="text-surface-500 max-w-md mb-8">
                {t('errors.notFoundMessage')}
            </p>
            <Link to="/">
                <Button variant="primary" size="lg" icon={Home}>
                    {t('errors.goHome')}
                </Button>
            </Link>
        </div>
    );
}
