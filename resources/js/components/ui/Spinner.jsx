import clsx from 'clsx';
import { Loader2 } from 'lucide-react';

export default function Spinner({ size = 'md', className, label = 'Loading...' }) {
    const sizeClasses = {
        sm: 'w-4 h-4',
        md: 'w-6 h-6',
        lg: 'w-10 h-10',
        xl: 'w-16 h-16',
    };

    return (
        <div className={clsx('flex flex-col items-center justify-center gap-3', className)} role="status">
            <Loader2
                className={clsx('animate-spin text-brand-500', sizeClasses[size])}
            />
            {label && (
                <span className="text-sm text-surface-500 dark:text-surface-400">
                    {label}
                </span>
            )}
            <span className="sr-only">Loading</span>
        </div>
    );
}

/** Full page loading spinner */
export function PageSpinner() {
    return (
        <div className="min-h-[60vh] flex items-center justify-center">
            <Spinner size="lg" />
        </div>
    );
}

/** Inline skeleton placeholder */
export function Skeleton({ className, ...props }) {
    return (
        <div
            className={clsx('skeleton rounded-lg', className)}
            {...props}
        />
    );
}
