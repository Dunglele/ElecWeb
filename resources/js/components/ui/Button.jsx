import { forwardRef } from 'react';
import clsx from 'clsx';
import { Loader2 } from 'lucide-react';

const variants = {
    primary:
        'bg-brand-600 text-white hover:bg-brand-700 focus:ring-brand-500 shadow-sm shadow-brand-600/20',
    secondary:
        'bg-surface-100 text-surface-900 hover:bg-surface-200 focus:ring-surface-400 dark:bg-surface-800 dark:text-surface-100 dark:hover:bg-surface-700',
    outline:
        'border-2 border-brand-600 text-brand-600 hover:bg-brand-50 focus:ring-brand-500 dark:border-brand-400 dark:text-brand-400 dark:hover:bg-brand-950',
    ghost:
        'text-surface-600 hover:bg-surface-100 hover:text-surface-900 focus:ring-surface-400 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100',
    danger:
        'bg-danger-500 text-white hover:bg-danger-600 focus:ring-danger-500 shadow-sm shadow-danger-500/20',
    success:
        'bg-success-500 text-white hover:bg-success-600 focus:ring-success-500',
};

const sizes = {
    sm: 'px-3 py-1.5 text-sm gap-1.5',
    md: 'px-4 py-2 text-sm gap-2',
    lg: 'px-6 py-3 text-base gap-2.5',
    xl: 'px-8 py-4 text-lg gap-3',
    icon: 'p-2',
};

const Button = forwardRef(
    (
        {
            variant = 'primary',
            size = 'md',
            isLoading = false,
            disabled = false,
            icon: Icon,
            iconRight: IconRight,
            children,
            className,
            ...props
        },
        ref,
    ) => {
        return (
            <button
                ref={ref}
                disabled={disabled || isLoading}
                className={clsx(
                    'inline-flex items-center justify-center font-medium rounded-xl',
                    'transition-all duration-200 ease-out',
                    'focus:outline-none focus:ring-2 focus:ring-offset-2',
                    'disabled:opacity-50 disabled:cursor-not-allowed disabled:pointer-events-none',
                    'active:scale-[0.97]',
                    'dark:focus:ring-offset-surface-900',
                    variants[variant],
                    sizes[size],
                    className,
                )}
                {...props}
            >
                {isLoading ? (
                    <Loader2 className="w-4 h-4 animate-spin" />
                ) : Icon ? (
                    <Icon className="w-4 h-4" />
                ) : null}
                {children}
                {IconRight && !isLoading && <IconRight className="w-4 h-4" />}
            </button>
        );
    },
);

Button.displayName = 'Button';

export default Button;
