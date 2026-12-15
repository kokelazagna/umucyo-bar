// D-127: the only script of the landing page is the cash count to try. The theme switch is the app's (ui/theme.js).
// Nothing a visitor types leaves the page.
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
        if (!digits) answer.textContent = 'The difference appears here.';
        else if (difference === 0) answer.textContent = 'The count matches.';
        else answer.textContent = `${format(Math.abs(difference))} RWF ${difference < 0 ? 'short' : 'too much'}.`;
    }, 450);
});
till.addEventListener('submit', (event) => event.preventDefault());
