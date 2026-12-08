/**
 * Lightweight Accessible Horizontal Scroll-Snap Slider (PDP Related Products)
 * - Uses native CSS scroll-snap (no layout shift, local horizontal overflow only)
 * - Controls: Prev / Next 44px buttons + keyboard ArrowLeft / ArrowRight on track
 * - Respects prefers-reduced-motion
 */
export function initSliders(root = document) {
    const ac = new AbortController();

    root.querySelectorAll('[data-slider]').forEach((slider) => {
        const track = slider.querySelector('[data-slider-track]');
        const prevBtn = slider.querySelector('[data-slider-prev]');
        const nextBtn = slider.querySelector('[data-slider-next]');
        if (!track) return;

        const prefersReducedMotion = () =>
            window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const scrollStep = () => Math.max(260, Math.round(track.clientWidth * 0.8));

        const syncButtons = () => {
            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
            if (prevBtn) prevBtn.disabled = track.scrollLeft <= 2;
            if (nextBtn) nextBtn.disabled = track.scrollLeft >= maxScroll - 2;
        };

        const slideBy = (delta) => {
            track.scrollBy({
                left: delta,
                behavior: prefersReducedMotion() ? 'auto' : 'smooth',
            });
        };

        prevBtn?.addEventListener('click', () => slideBy(-scrollStep()), { signal: ac.signal });
        nextBtn?.addEventListener('click', () => slideBy(scrollStep()), { signal: ac.signal });

        track.addEventListener(
            'keydown',
            (event) => {
                if (event.key === 'ArrowRight') {
                    event.preventDefault();
                    slideBy(scrollStep());
                } else if (event.key === 'ArrowLeft') {
                    event.preventDefault();
                    slideBy(-scrollStep());
                }
            },
            { signal: ac.signal }
        );

        track.addEventListener('scroll', syncButtons, { passive: true, signal: ac.signal });
        window.addEventListener('resize', syncButtons, { passive: true, signal: ac.signal });
        syncButtons();
    });

    return () => ac.abort();
}
