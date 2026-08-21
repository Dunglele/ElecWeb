import { useState, useEffect, useCallback } from 'react';
import productService from '@/services/productService';
import useFilterStore from '@/stores/useFilterStore';
import useDebounce from './useDebounce';

/**
 * Hook for fetching products with parametric search
 * @param {string} categorySlug - Category to filter by
 * @param {string} searchQuery - Search text
 */
export default function useProducts(categorySlug, searchQuery = '') {
    const [products, setProducts] = useState([]);
    const [isLoading, setIsLoading] = useState(false);
    const [error, setError] = useState(null);

    const { activeFilters, sortBy, page, pageSize, setTotalItems } = useFilterStore();
    const debouncedSearch = useDebounce(searchQuery, 400);

    const fetchProducts = useCallback(async () => {
        setIsLoading(true);
        setError(null);
        try {
            const params = {
                category: categorySlug,
                search: debouncedSearch || undefined,
                filters: Object.keys(activeFilters).length > 0
                    ? JSON.stringify(activeFilters)
                    : undefined,
                sort: sortBy,
                page,
                page_size: pageSize,
            };

            const data = await productService.getProducts(params);
            setProducts(data.items || data);
            setTotalItems(data.total || (data.items || data).length);
        } catch (err) {
            setError(err.message);
        } finally {
            setIsLoading(false);
        }
    }, [categorySlug, debouncedSearch, activeFilters, sortBy, page, pageSize, setTotalItems]);

    useEffect(() => {
        fetchProducts();
    }, [fetchProducts]);

    return { products, isLoading, error, refetch: fetchProducts };
}
