import { useState, useEffect } from 'react';
import productService from '@/services/productService';

/**
 * Hook for fetching categories
 */
export default function useCategories() {
    const [categories, setCategories] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState(null);

    useEffect(() => {
        let cancelled = false;

        async function fetchCategories() {
            try {
                const data = await productService.getCategories();
                if (!cancelled) {
                    setCategories(data);
                    setIsLoading(false);
                }
            } catch (err) {
                if (!cancelled) {
                    setError(err.message);
                    setIsLoading(false);
                }
            }
        }

        fetchCategories();
        return () => { cancelled = true; };
    }, []);

    return { categories, isLoading, error };
}
