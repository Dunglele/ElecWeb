import { useState, useEffect } from 'react';
import { BREAKPOINTS } from '@/utils/constants';

/**
 * Media query hook for responsive design
 * @param {string} breakpoint - 'sm' | 'md' | 'lg' | 'xl' | '2xl' or a custom query
 * @returns {boolean} Whether the media query matches
 */
export default function useMediaQuery(breakpoint) {
    const query =
        BREAKPOINTS[breakpoint] != null
            ? `(min-width: ${BREAKPOINTS[breakpoint]}px)`
            : breakpoint;

    const [matches, setMatches] = useState(() => {
        if (typeof window === 'undefined') return false;
        return window.matchMedia(query).matches;
    });

    useEffect(() => {
        const mediaQuery = window.matchMedia(query);
        const handler = (e) => setMatches(e.matches);

        mediaQuery.addEventListener('change', handler);
        setMatches(mediaQuery.matches);

        return () => mediaQuery.removeEventListener('change', handler);
    }, [query]);

    return matches;
}
