import { forwardRef } from 'react';
import clsx from 'clsx';
import { ChevronDown } from 'lucide-react';

const Select = forwardRef(
    ({ label, error, options = [], placeholder, className, id, ...props }, ref) => {
        const selectId = id || label?.toLowerCase().replace(/\s+/g, '-');

        return (
            <div className="space-y-1.5">
                {label && (
                    <label
                        htmlFor={selectId}
                        className="block text-sm font-medium text-surface-700 dark:text-surface-300"
                    >
                        {label}
                    </label>
                )}
                <div className="relative">
                    <select
                        ref={ref}
                        id={selectId}
                        className={clsx(
                            'w-full rounded-xl border bg-white px-4 py-2.5 pr-10 text-sm appearance-none',
                            'transition-all duration-200',
                            'focus:outline-none focus:ring-2 focus:ring-offset-1',
                            'dark:bg-surface-800 dark:border-surface-700 dark:text-surface-100 dark:focus:ring-offset-surface-900',
                            error
                                ? 'border-danger-400 focus:ring-danger-500'
                                : 'border-surface-300 focus:ring-brand-500 dark:border-surface-600',
                            className,
                        )}
                        {...props}
                    >
                        {placeholder && (
                            <option value="" disabled>
                                {placeholder}
                            </option>
                        )}
                        {options.map((opt) => (
                            <option
                                key={typeof opt === 'string' ? opt : opt.value}
                                value={typeof opt === 'string' ? opt : opt.value}
                            >
                                {typeof opt === 'string' ? opt : opt.label}
                            </option>
                        ))}
                    </select>
                    <ChevronDown className="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-surface-400 pointer-events-none" />
                </div>
                {error && (
                    <p className="text-xs text-danger-500">{error}</p>
                )}
            </div>
        );
    },
);

Select.displayName = 'Select';

export default Select;
