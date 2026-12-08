// Alpine CSP build (Q1 CSP fix, 2026-12-08): aam Alpine build
// expressions ko new Function() se chalata hai, jiske liye CSP mein
// 'unsafe-eval' chahiye hota hai. Yeh CSP build eval ke baghair
// chalta hai, is liye script-src se 'unsafe-eval' hataya ja saka.
// Yeh sirf Alpine ka build badalta hai - koi Alpine directive ya
// x-data expression NAHI badla gaya.
import Alpine from '@alpinejs/csp';

window.Alpine = Alpine;

Alpine.start();

// Delegated UI handlers (Q1 CSP fix, 2026-12-08): saare inline
// onclick/onsubmit handlers hataye gaye hain taake CSP script-src
// mein 'unsafe-inline' ki zaroorat na rahe. Yeh handlers app ke
// ek hi bahari script mein hain aur data-* attribute wale kisi bhi
// form/button par lagte hain, chahe woh baad mein render ho.
// Yeh sirf confirm/clipboard ka kaam karte hain - koi form data
// NAHI badalte aur koi request khud NAHI bhejte.

// Delete/approve jaisi form par data-confirm ho to submit se pehle
// confirm dikhata hai. Message data-confirm attribute se aata hai
// (Blade se HTML-escaped), kabhi JS code mein NAHI likha jata -
// is liye naam mein apostrophe ho to bhi string NAHI toot-ti.
document.addEventListener('submit', (event) => {
    const form = event.target;

    if (form instanceof HTMLFormElement && form.dataset.confirm) {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    }
});

document.addEventListener('click', (event) => {
    const target = event.target;

    if (!(target instanceof Element)) {
        return;
    }

    // Logout link (navigation): form ke andar <a> hai, is liye
    // click par form submit karna hai, link par NAHI jana.
    const submitLink = target.closest('[data-submit-closest-form]');

    if (submitLink) {
        event.preventDefault();
        submitLink.closest('form')?.submit();

        return;
    }

    // Copy password button: input ki value clipboard mein daalta
    // hai aur do second ke liye 'Copied' dikhata hai.
    const copyButton = target.closest('[data-copy-target]');

    if (copyButton) {
        const input = document.getElementById(copyButton.dataset.copyTarget);

        if (!input) {
            return;
        }

        navigator.clipboard.writeText(input.value);

        const original = copyButton.textContent;
        copyButton.textContent = 'Copied';
        setTimeout(() => {
            copyButton.textContent = original;
        }, 2000);
    }
});

// Auto-submit select (leave-encashment settings): saal badalte hi
// form submit karta hai, pehle jaisa onchange handler tha.
document.addEventListener('change', (event) => {
    const field = event.target;

    if (field instanceof HTMLElement && field.dataset.submitOnChange !== undefined) {
        field.form?.submit();
    }
});
