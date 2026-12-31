/**
 * v-reveal: the element rises into place the first time it comes near the screen.
 * Kept short, and started just below the screen, so nobody waits to see a product.
 * Neighbours that appear together follow one another. The styles are in app.css.
 * It uses a data attribute because Vue rewrites class names when a link re-renders.
 */
const calm = matchMedia('(prefers-reduced-motion: reduce)');

const observer = new IntersectionObserver((entries) => {
    entries.filter((e) => e.isIntersecting).forEach(({ target }, i) => {
        observer.unobserve(target);
        target.style.animationDelay = `${Math.min(i, 7) * 20}ms`;
        target.dataset.reveal = 'in';
        target.addEventListener('animationend', (event) => {
            if (event.target !== target) return;
            delete target.dataset.reveal;
            target.style.animationDelay = '';
        });
    });
}, { rootMargin: '0px 0px 25% 0px' });

export const vReveal = {
    mounted(el) {
        if (calm.matches) return;
        el.dataset.reveal = 'wait';
        observer.observe(el);
    },
    unmounted: (el) => observer.unobserve(el),
};
