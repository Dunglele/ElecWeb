import { create } from 'zustand';

const useFilterStore = create((set, get) => ({
    /** Available filter groups from API, e.g. { voltage: ['5V','3.3V'], package: ['0603','0805'] } */
    availableFilters: {},

    /** Currently selected filters, e.g. { voltage: ['5V'], package: ['0805'] } */
    activeFilters: {},

    /** Sort option */
    sortBy: 'relevance',

    /** Pagination */
    page: 1,
    pageSize: 20,
    totalItems: 0,

    setAvailableFilters: (filters) => set({ availableFilters: filters }),

    setFilter: (key, value) => {
        set((state) => {
            const current = state.activeFilters[key] || [];
            const updated = current.includes(value)
                ? current.filter((v) => v !== value)
                : [...current, value];

            const newFilters = { ...state.activeFilters };
            if (updated.length === 0) {
                delete newFilters[key];
            } else {
                newFilters[key] = updated;
            }

            return { activeFilters: newFilters, page: 1 };
        });
    },

    setRangeFilter: (key, min, max) => {
        set((state) => ({
            activeFilters: {
                ...state.activeFilters,
                [key]: { min, max },
            },
            page: 1,
        }));
    },

    removeFilter: (key, value) => {
        set((state) => {
            const current = state.activeFilters[key];
            if (!current) return state;

            if (Array.isArray(current)) {
                const updated = current.filter((v) => v !== value);
                const newFilters = { ...state.activeFilters };
                if (updated.length === 0) {
                    delete newFilters[key];
                } else {
                    newFilters[key] = updated;
                }
                return { activeFilters: newFilters, page: 1 };
            }

            const newFilters = { ...state.activeFilters };
            delete newFilters[key];
            return { activeFilters: newFilters, page: 1 };
        });
    },

    clearFilters: () => set({ activeFilters: {}, page: 1 }),

    setSortBy: (sortBy) => set({ sortBy, page: 1 }),

    setPage: (page) => set({ page }),

    setPageSize: (pageSize) => set({ pageSize, page: 1 }),

    setTotalItems: (totalItems) => set({ totalItems }),

    /** Build query params for API call */
    getQueryParams: () => {
        const { activeFilters, sortBy, page, pageSize } = get();
        return {
            filters: JSON.stringify(activeFilters),
            sort: sortBy,
            page,
            page_size: pageSize,
        };
    },
}));

export default useFilterStore;
