import clsx from 'clsx';
import { X, CheckCircle, AlertCircle, AlertTriangle, Info } from 'lucide-react';
import useUIStore from '@/stores/useUIStore';

const icons = {
    success: CheckCircle,
    error: AlertCircle,
    warning: AlertTriangle,
    info: Info,
};

const styles = {
    success: 'bg-success-500/10 border-success-500/30 text-success-600 dark:text-success-400',
    error: 'bg-danger-400/10 border-danger-400/30 text-danger-600 dark:text-danger-400',
    warning: 'bg-warning-400/10 border-warning-400/30 text-warning-500 dark:text-warning-400',
    info: 'bg-brand-500/10 border-brand-500/30 text-brand-600 dark:text-brand-400',
};

function ToastItem({ toast }) {
    const removeToast = useUIStore((s) => s.removeToast);
    const Icon = icons[toast.type] || icons.info;

    return (
        <div
            className={clsx(
                'flex items-start gap-3 px-4 py-3 rounded-xl border backdrop-blur-xl shadow-lg',
                'animate-slide-up',
                'min-w-[300px] max-w-[420px]',
                styles[toast.type] || styles.info,
            )}
        >
            <Icon className="w-5 h-5 mt-0.5 shrink-0" />
            <div className="flex-1 min-w-0">
                {toast.title && (
                    <p className="text-sm font-semibold">{toast.title}</p>
                )}
                <p className="text-sm opacity-90">{toast.message}</p>
            </div>
            <button
                onClick={() => removeToast(toast.id)}
                className="p-0.5 rounded hover:bg-black/10 dark:hover:bg-white/10 transition-colors shrink-0"
            >
                <X className="w-4 h-4" />
            </button>
        </div>
    );
}

export default function ToastContainer() {
    const toasts = useUIStore((s) => s.toasts);

    if (toasts.length === 0) return null;

    return (
        <div className="fixed bottom-6 right-6 z-[100] flex flex-col gap-2">
            {toasts.map((toast) => (
                <ToastItem key={toast.id} toast={toast} />
            ))}
        </div>
    );
}
