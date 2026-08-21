import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Download, Maximize2, Minimize2, FileText, ExternalLink } from 'lucide-react';
import Button from '@/components/ui/Button';

export default function DatasheetViewer({ url, partNumber }) {
    const { t } = useTranslation();
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [hasError, setHasError] = useState(false);

    if (!url) {
        return (
            <div className="flex flex-col items-center justify-center py-12 text-center">
                <FileText className="w-12 h-12 text-surface-300 dark:text-surface-600 mb-3" />
                <p className="text-sm text-surface-500">{t('product.datasheet')} not available</p>
            </div>
        );
    }

    if (hasError) {
        return (
            <div className="flex flex-col items-center justify-center py-12 text-center space-y-4">
                <FileText className="w-12 h-12 text-surface-300 dark:text-surface-600" />
                <p className="text-sm text-surface-500">Unable to display datasheet in browser</p>
                <div className="flex gap-2">
                    <Button variant="primary" icon={Download} onClick={() => window.open(url, '_blank')}>{t('product.downloadDatasheet')}</Button>
                    <Button variant="outline" icon={ExternalLink} onClick={() => window.open(url, '_blank')}>{t('product.viewDatasheet')}</Button>
                </div>
            </div>
        );
    }

    return (
        <div className={isFullscreen ? 'fixed inset-0 z-50 bg-white dark:bg-surface-900 flex flex-col' : 'relative'}>
            {/* Toolbar */}
            <div className="flex items-center justify-between px-4 py-2 bg-surface-50 dark:bg-surface-800 border-b border-surface-200 dark:border-surface-700 rounded-t-xl">
                <div className="flex items-center gap-2">
                    <FileText className="w-4 h-4 text-brand-500" />
                    <span className="text-sm font-medium text-surface-700 dark:text-surface-300">{partNumber} — {t('product.datasheet')}</span>
                </div>
                <div className="flex items-center gap-1">
                    <a href={url} download target="_blank" rel="noopener noreferrer"
                        className="p-1.5 rounded-lg text-surface-500 hover:bg-surface-200 dark:hover:bg-surface-700 transition-colors" title={t('product.downloadDatasheet')}>
                        <Download className="w-4 h-4" />
                    </a>
                    <button onClick={() => setIsFullscreen(!isFullscreen)}
                        className="p-1.5 rounded-lg text-surface-500 hover:bg-surface-200 dark:hover:bg-surface-700 transition-colors">
                        {isFullscreen ? <Minimize2 className="w-4 h-4" /> : <Maximize2 className="w-4 h-4" />}
                    </button>
                </div>
            </div>
            {/* PDF Embed */}
            <iframe src={`${url}#toolbar=0`} title={`${partNumber} Datasheet`}
                className={isFullscreen ? 'flex-1 w-full' : 'w-full h-[600px] rounded-b-xl'}
                onError={() => setHasError(true)}
            />
        </div>
    );
}
