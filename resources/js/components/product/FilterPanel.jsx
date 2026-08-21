import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { SlidersHorizontal, X, ChevronDown, ChevronUp } from 'lucide-react';
import clsx from 'clsx';
import useFilterStore from '@/stores/useFilterStore';
import Button from '@/components/ui/Button';

export default function FilterPanel({ filterOptions = [] }) {
    const { t } = useTranslation();
    const { activeFilters, setFilter, setRangeFilter, removeFilter, clearFilters } = useFilterStore();
    const [expandedSections, setExpandedSections] = useState({});

    const toggleSection = (key) => {
        setExpandedSections((prev) => ({ ...prev, [key]: !prev[key] }));
    };

    const activeCount = Object.values(activeFilters).reduce(
        (sum, v) => sum + (Array.isArray(v) ? v.length : 1), 0
    );

    return (
        <div className="space-y-4">
            {/* Header */}
            <div className="flex items-center justify-between">
                <div className="flex items-center gap-2">
                    <SlidersHorizontal className="w-4 h-4 text-brand-600 dark:text-brand-400" />
                    <h3 className="font-semibold text-surface-900 dark:text-surface-100">{t('filter.title')}</h3>
                    {activeCount > 0 && (
                        <span className="px-2 py-0.5 text-xs font-medium bg-brand-100 text-brand-700 rounded-full dark:bg-brand-900 dark:text-brand-300">{activeCount}</span>
                    )}
                </div>
                {activeCount > 0 && (
                    <button onClick={clearFilters} className="text-xs text-brand-600 hover:text-brand-700 dark:text-brand-400 font-medium">{t('filter.clearAll')}</button>
                )}
            </div>

            {/* Active Filter Chips */}
            {activeCount > 0 && (
                <div className="flex flex-wrap gap-1.5">
                    {Object.entries(activeFilters).map(([key, values]) => {
                        if (Array.isArray(values)) {
                            return values.map((val) => (
                                <span key={`${key}-${val}`} className="inline-flex items-center gap-1 px-2 py-1 text-xs bg-brand-50 text-brand-700 rounded-lg border border-brand-200 dark:bg-brand-950 dark:text-brand-300 dark:border-brand-800">
                                    {val}
                                    <button onClick={() => removeFilter(key, val)} className="hover:text-danger-500"><X className="w-3 h-3" /></button>
                                </span>
                            ));
                        }
                        return (
                            <span key={key} className="inline-flex items-center gap-1 px-2 py-1 text-xs bg-brand-50 text-brand-700 rounded-lg border border-brand-200 dark:bg-brand-950 dark:text-brand-300 dark:border-brand-800">
                                {key}: {values.min}–{values.max}
                                <button onClick={() => removeFilter(key)} className="hover:text-danger-500"><X className="w-3 h-3" /></button>
                            </span>
                        );
                    })}
                </div>
            )}

            {/* Filter Sections */}
            {filterOptions.map((section) => {
                const isExpanded = expandedSections[section.key] !== false;
                return (
                    <div key={section.key} className="border-t border-surface-200 dark:border-surface-700 pt-3">
                        <button onClick={() => toggleSection(section.key)} className="w-full flex items-center justify-between text-sm font-medium text-surface-800 dark:text-surface-200 mb-2">
                            <span>{t(`filter.${section.key}`) || section.label}</span>
                            {isExpanded ? <ChevronUp className="w-4 h-4 text-surface-400" /> : <ChevronDown className="w-4 h-4 text-surface-400" />}
                        </button>
                        {isExpanded && (
                            <div className="space-y-1.5 animate-fade-in">
                                {section.type === 'checkbox' && section.values.map((val) => {
                                    const isActive = (activeFilters[section.key] || []).includes(val.value);
                                    return (
                                        <label key={val.value} className="flex items-center gap-2 px-1 py-1 rounded-lg hover:bg-surface-50 dark:hover:bg-surface-800 cursor-pointer text-sm transition-colors">
                                            <input type="checkbox" checked={isActive} onChange={() => setFilter(section.key, val.value)}
                                                className="w-4 h-4 rounded border-surface-300 text-brand-600 focus:ring-brand-500 dark:border-surface-600 dark:bg-surface-700" />
                                            <span className={clsx('flex-1', isActive ? 'text-surface-900 dark:text-surface-100 font-medium' : 'text-surface-600 dark:text-surface-400')}>{val.label}</span>
                                            {val.count != null && <span className="text-xs text-surface-400">({val.count})</span>}
                                        </label>
                                    );
                                })}
                                {section.type === 'range' && (
                                    <div className="flex items-center gap-2">
                                        <input type="number" placeholder={t('filter.min')}
                                            className="w-full px-2 py-1.5 text-sm rounded-lg border border-surface-300 dark:border-surface-600 dark:bg-surface-800 dark:text-surface-100 focus:ring-brand-500 focus:border-brand-500"
                                            onChange={(e) => setRangeFilter(section.key, e.target.value, activeFilters[section.key]?.max)} />
                                        <span className="text-surface-400">–</span>
                                        <input type="number" placeholder={t('filter.max')}
                                            className="w-full px-2 py-1.5 text-sm rounded-lg border border-surface-300 dark:border-surface-600 dark:bg-surface-800 dark:text-surface-100 focus:ring-brand-500 focus:border-brand-500"
                                            onChange={(e) => setRangeFilter(section.key, activeFilters[section.key]?.min, e.target.value)} />
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
