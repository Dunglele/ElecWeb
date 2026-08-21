import clsx from 'clsx';

const variantStyles = {
    success: 'bg-success-500/10 text-success-600 border-success-500/20 dark:bg-success-500/15 dark:text-success-400',
    warning: 'bg-warning-400/10 text-warning-500 border-warning-400/20 dark:bg-warning-400/15 dark:text-warning-400',
    danger: 'bg-danger-400/10 text-danger-600 border-danger-400/20 dark:bg-danger-400/15 dark:text-danger-400',
    info: 'bg-brand-500/10 text-brand-600 border-brand-500/20 dark:bg-brand-500/15 dark:text-brand-400',
    neutral: 'bg-surface-100 text-surface-600 border-surface-200 dark:bg-surface-800 dark:text-surface-400 dark:border-surface-700',
};

const sizeStyles = {
    sm: 'px-2 py-0.5 text-xs',
    md: 'px-2.5 py-1 text-xs',
    lg: 'px-3 py-1.5 text-sm',
};

export default function Badge({
    children,
    variant = 'neutral',
    size = 'md',
    dot = false,
    className,
}) {
    return (
        <span
            className={clsx(
                'inline-flex items-center gap-1.5 font-medium rounded-full border',
                'transition-colors duration-200',
                variantStyles[variant],
                sizeStyles[size],
                className,
            )}
        >
            {dot && (
                <span
                    className={clsx(
                        'w-1.5 h-1.5 rounded-full',
                        variant === 'success' && 'bg-success-500',
                        variant === 'warning' && 'bg-warning-500',
                        variant === 'danger' && 'bg-danger-500',
                        variant === 'info' && 'bg-brand-500',
                        variant === 'neutral' && 'bg-surface-400',
                    )}
                />
            )}
            {children}
        </span>
    );
}
