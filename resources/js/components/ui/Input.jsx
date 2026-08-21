import { forwardRef } from 'react';
import clsx from 'clsx';

const Input = forwardRef(
    ({ label, error, hint, icon: Icon, className, id, ...props }, ref) => {
        const inputId = id || label?.toLowerCase().replace(/\s+/g, '-');

        return (
            <div className="space-y-1.5">
                {label && (
                    <label
                        htmlFor={inputId}
                        className="block text-sm font-medium text-surface-700 dark:text-surface-300"
                    >
                        {label}
                    </label>
                )}
                <div className="relative">
                    {Icon && (
                        <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <Icon className="w-4 h-4 text-surface-400" />
                        </div>
                    )}
                    <input
                        ref={ref}
                        id={inputId}
                        className={clsx(
                            'w-full rounded-xl border bg-white px-4 py-2.5 text-sm',
                            'transition-all duration-200',
                            'placeholder:text-surface-400',
                            'focus:outline-none focus:ring-2 focus:ring-offset-1',
                            'dark:bg-surface-800 dark:border-surface-700 dark:text-surface-100 dark:focus:ring-offset-surface-900',
                            Icon && 'pl-10',
                            error
                                ? 'border-danger-400 focus:ring-danger-500 focus:border-danger-500'
                                : 'border-surface-300 focus:ring-brand-500 focus:border-brand-500 dark:border-surface-600',
                            className,
                        )}
                        {...props}
                    />
                </div>
                {hint && !error && (
                    <p className="text-xs text-surface-500">{hint}</p>
                )}
                {error && (
                    <p className="text-xs text-danger-500 flex items-center gap-1">
                        <span className="inline-block w-1 h-1 bg-danger-500 rounded-full" />
                        {error}
                    </p>
                )}
            </div>
        );
    },
);

Input.displayName = 'Input';

export default Input;
