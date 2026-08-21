import { Sun, Moon, Monitor } from 'lucide-react';
import useThemeStore from '@/stores/useThemeStore';
import clsx from 'clsx';

export default function ThemeToggle({ showLabel = false }) {
    const { theme, setTheme } = useThemeStore();

    const options = [
        { value: 'light', icon: Sun, label: 'Light' },
        { value: 'dark', icon: Moon, label: 'Dark' },
        { value: 'system', icon: Monitor, label: 'System' },
    ];

    return (
        <div className="flex items-center gap-1 p-1 rounded-xl bg-surface-100 dark:bg-surface-800 border border-surface-200 dark:border-surface-700">
            {options.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    onClick={() => setTheme(value)}
                    title={label}
                    className={clsx(
                        'p-1.5 rounded-lg transition-all duration-200',
                        theme === value
                            ? 'bg-white text-brand-600 shadow-sm dark:bg-surface-700 dark:text-brand-400'
                            : 'text-surface-400 hover:text-surface-600 dark:hover:text-surface-300',
                    )}
                >
                    <Icon className="w-4 h-4" />
                    {showLabel && (
                        <span className="ml-1 text-xs">{label}</span>
                    )}
                </button>
            ))}
        </div>
    );
}
