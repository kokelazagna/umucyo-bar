// D-123: the landing page. Without this file everything still reads in order; only the changing screen, the warming
// light and the live cash count are added here. Nothing a visitor types leaves the page.
const bar = document.querySelector('[data-lp-bar]');
const onScroll = () => bar.classList.toggle('is-scrolled', window.scrollY > 8);
window.addEventListener('scroll', onScroll, { passive: true });
onScroll();

const night = document.querySelector('[data-lp-night]');
const steps = [...night.querySelectorAll('[data-lp-step]')];
const screens = [...night.querySelectorAll('.lp-stage img')];
const show = (index) => {
    night.dataset.step = String(index);
    steps.forEach((step, i) => step.classList.toggle('is-on', i === index));
    screens.forEach((screen, i) => screen.classList.toggle('is-on', i === index));
};
show(0);
night.classList.add('is-live');
// The step that crosses the middle of the window is the current one.
const observer = new IntersectionObserver((entries) => {
    entries.filter((entry) => entry.isIntersecting).forEach((entry) => show(Number(entry.target.dataset.lpStep)));
}, { rootMargin: '-50% 0px -50% 0px' });
steps.forEach((step) => observer.observe(step));

const till = document.querySelector('[data-lp-count]');
const input = till.querySelector('input');
const answer = till.querySelector('[data-lp-answer]');
const expected = Number(till.dataset.expected);
const format = (amount) => amount.toLocaleString('en-US');
let wait;
input.addEventListener('input', () => {
    const digits = input.value.replace(/\D/g, '').slice(0, 9);
    input.value = digits ? format(Number(digits)) : '';
    clearTimeout(wait);
    // A short pause, so half-typed amounts are not announced.
    wait = setTimeout(() => {
        const difference = Number(digits) - expected;
        answer.dataset.result = digits ? (difference === 0 ? 'match' : 'differs') : '';
        if (!digits) answer.textContent = 'Type an amount to see the difference.';
        else if (difference === 0) answer.textContent = 'It matches. Good night.';
        else if (difference < 0) answer.textContent = `${format(-difference)} RWF short. Tonight, someone still remembers why.`;
        else answer.textContent = `${format(difference)} RWF too much. A sale was probably not recorded.`;
    }, 450);
});
till.addEventListener('submit', (event) => event.preventDefault());
