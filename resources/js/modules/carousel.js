/**
 * Lightweight Accessible Technical Carousel (no autoplay, no external libraries)
 * - CSS Grid stacked slides (zero height/CLS shift across all slides & viewports)
 * - Inactive slides use visibility:hidden + inert + aria-hidden="true" + pointer-events-none
 * - Focus-safe navigation: transfers focus to matching visible CTA/control before hiding old slide
 * - Controls: Prev/Next buttons, Dot indicators, Keyboard (ArrowLeft/ArrowRight/Home/End)
 * - Touch & Pointer horizontal swipe (>= 40px threshold)
 * - Respects prefers-reduced-motion via CSS
 * - Clean AbortController teardown for partial DOM reinit
 */
const FOCUSABLE_SELECTOR = 'a[href], button:not(:disabled), [tabindex]:not([tabindex="-1"])';

export function initCarousel(root = document) {
    const ac = new AbortController();

    root.querySelectorAll('[data-carousel]').forEach((carousel) => {
        const slides = Array.from(carousel.querySelectorAll('[data-carousel-slide]'));
        const dots = Array.from(carousel.querySelectorAll('[data-carousel-dot]'));
        const prevBtn = carousel.querySelector('[data-carousel-prev]');
        const nextBtn = carousel.querySelector('[data-carousel-next]');
        const controls = carousel.querySelector('[data-carousel-controls]');
        const liveEl = carousel.querySelector('[data-carousel-live]');
        const viewport = carousel.querySelector('[data-carousel-viewport]') || carousel;

        if (slides.length === 0) return;

        let currentIndex = slides.findIndex(
            (s) => s.getAttribute('aria-hidden') === 'false' && !s.hasAttribute('inert')
        );
        if (currentIndex < 0) currentIndex = 0;

        const setSlideState = (slide, active) => {
            if (active) {
                slide.inert = false;
                slide.removeAttribute('inert');
                slide.setAttribute('aria-hidden', 'false');
                slide.classList.add('visible', 'opacity-100', 'pointer-events-auto', 'z-10');
                slide.classList.remove('invisible', 'opacity-0', 'pointer-events-none', 'z-0');
            } else {
                slide.inert = true;
                slide.setAttribute('inert', '');
                slide.setAttribute('aria-hidden', 'true');
                slide.classList.add('invisible', 'opacity-0', 'pointer-events-none', 'z-0');
                slide.classList.remove('visible', 'opacity-100', 'pointer-events-auto', 'z-10');
            }
        };

        const goTo = (nextIdx, { announce = true, syncDotFocus = false } = {}) => {
            const total = slides.length;
            const targetIndex = ((nextIdx % total) + total) % total;

            const activeEl = document.activeElement;
            const focusedSlideIndex = slides.findIndex((s) => activeEl && s.contains(activeEl));
            let focusedCtaOffset = -1;
            if (focusedSlideIndex >= 0 && focusedSlideIndex !== targetIndex) {
                const oldFocusables = Array.from(slides[focusedSlideIndex].querySelectorAll(FOCUSABLE_SELECTOR));
                focusedCtaOffset = Math.max(0, oldFocusables.indexOf(activeEl));
            }

            currentIndex = targetIndex;

            // 1. Activate target slide first so its controls/CTAs are focusable before hiding old slide
            setSlideState(slides[currentIndex], true);

            // 2. Transfer focus safely if user was focused inside the previously active slide
            if (focusedSlideIndex >= 0 && focusedSlideIndex !== currentIndex) {
                const newFocusables = Array.from(slides[currentIndex].querySelectorAll(FOCUSABLE_SELECTOR));
                const nextTarget =
                    newFocusables[Math.min(focusedCtaOffset, newFocusables.length - 1)] ||
                    dots[currentIndex] ||
                    carousel;
                if (nextTarget && typeof nextTarget.focus === 'function') {
                    nextTarget.focus({ preventScroll: true });
                }
            } else if (syncDotFocus && dots[currentIndex]) {
                dots[currentIndex].focus({ preventScroll: true });
            }

            // 3. Deactivate & inert all non-active slides
            slides.forEach((slide, i) => {
                if (i !== currentIndex) {
                    setSlideState(slide, false);
                }
            });

            dots.forEach((dot, i) => {
                const active = i === currentIndex;
                dot.setAttribute('aria-pressed', String(active));
                dot.setAttribute('aria-current', active ? 'true' : 'false');
                const pill = dot.querySelector('[data-dot-pill]');
                if (pill) {
                    pill.classList.toggle('bg-[#004A85]', active);
                    pill.classList.toggle('w-6', active);
                    pill.classList.toggle('bg-[#8C959F]/60', !active);
                    pill.classList.toggle('w-2.5', !active);
                }
            });

            if (announce && liveEl) {
                const title = slides[currentIndex].dataset.slideTitle || '';
                liveEl.textContent = `Slide ${currentIndex + 1} / ${total}${title ? ': ' + title : ''}`;
            }
        };

        goTo(currentIndex, { announce: false });

        prevBtn?.addEventListener('click', () => goTo(currentIndex - 1), { signal: ac.signal });
        nextBtn?.addEventListener('click', () => goTo(currentIndex + 1), { signal: ac.signal });

        dots.forEach((dot, i) => {
            dot.addEventListener('click', () => goTo(i), { signal: ac.signal });
        });

        carousel.addEventListener(
            'keydown',
            (event) => {
                const target = event.target;
                if (!(target instanceof Element)) return;
                if (target.closest('input, textarea, select, [contenteditable="true"]')) return;

                const onRoot = target === carousel;
                const onControls = Boolean(controls && controls.contains(target));
                const onActiveSlide = Boolean(slides[currentIndex] && slides[currentIndex].contains(target));
                if (!onRoot && !onControls && !onActiveSlide) return;

                const onDot = dots.includes(target);

                if (event.key === 'ArrowRight') {
                    event.preventDefault();
                    goTo(currentIndex + 1, { syncDotFocus: onDot });
                } else if (event.key === 'ArrowLeft') {
                    event.preventDefault();
                    goTo(currentIndex - 1, { syncDotFocus: onDot });
                } else if (event.key === 'Home') {
                    event.preventDefault();
                    goTo(0, { syncDotFocus: onDot });
                } else if (event.key === 'End') {
                    event.preventDefault();
                    goTo(slides.length - 1, { syncDotFocus: onDot });
                }
            },
            { signal: ac.signal }
        );

        // Touch swipe support (mobile)
        let touchStartX = null;
        let touchStartY = null;

        viewport.addEventListener(
            'touchstart',
            (event) => {
                const t = event.changedTouches?.[0];
                if (!t) return;
                touchStartX = t.clientX;
                touchStartY = t.clientY;
            },
            { passive: true, signal: ac.signal }
        );

        viewport.addEventListener(
            'touchend',
            (event) => {
                const t = event.changedTouches?.[0];
                if (!t || touchStartX === null || touchStartY === null) return;
                const dx = t.clientX - touchStartX;
                const dy = t.clientY - touchStartY;
                touchStartX = null;
                touchStartY = null;
                if (Math.abs(dx) >= 40 && Math.abs(dx) > Math.abs(dy)) {
                    goTo(dx < 0 ? currentIndex + 1 : currentIndex - 1);
                }
            },
            { passive: true, signal: ac.signal }
        );

        // Pointer drag fallback (mouse/pen swipe)
        let ptrStartX = null;
        viewport.addEventListener(
            'pointerdown',
            (event) => {
                if (event.pointerType === 'touch') return;
                if (event.target.closest('a, button')) return;
                ptrStartX = event.clientX;
            },
            { signal: ac.signal }
        );

        viewport.addEventListener(
            'pointerup',
            (event) => {
                if (event.pointerType === 'touch' || ptrStartX === null) return;
                const dx = event.clientX - ptrStartX;
                ptrStartX = null;
                if (Math.abs(dx) >= 40) {
                    goTo(dx < 0 ? currentIndex + 1 : currentIndex - 1);
                }
            },
            { signal: ac.signal }
        );
    });

    return () => ac.abort();
}
