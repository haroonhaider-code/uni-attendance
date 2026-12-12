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

// Ek hi submit handler (UX review must-fix 1 + should-fix 14,
// 2026-12-12): pehle data-confirm wala sawal, phir hi buttons band.
// Pehle layout mein alag inline script pehle chalti thi aur button
// band kar deti thi, phir confirm cancel hone par button hamesha
// ke liye band reh jata tha. Ab cancel par kuch band NAHI hota.
// Confirm ke baad form ke SAARE submit buttons band hote hain
// (Approve ke saath Reject bhi), halke (opacity) dikhte hain,
// aria-busy lagta hai aur dabaye gaye button par chhota
// "Saving..." likha aata hai - taake user ko pata chale kaam ho
// raha hai aur doosri click se wohi request dobara na jaye.
// Yeh server wali hifazat (transaction + lock + unique index) ki
// jagah NAHI hai, sirf pehli parat hai. Message data-confirm
// attribute se aata hai (Blade se HTML-escaped), kabhi JS code
// mein NAHI likha jata - is liye naam mein apostrophe ho to bhi
// string NAHI toot-ti. GET wali filter form par "Saving..." NAHI
// likhte (wahan kuch save nahi hota), sirf buttons band hote hain.
document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();

        return;
    }

    form.setAttribute('aria-busy', 'true');

    // type na likha ho to form ke andar button submit hi hota hai,
    // is liye woh bhi band hota hai.
    form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach((button) => {
        button.disabled = true;
        button.classList.add('opacity-50', 'cursor-not-allowed');
    });

    const submitter = event.submitter;

    if (submitter instanceof HTMLButtonElement && form.method.toLowerCase() !== 'get') {
        submitter.textContent = 'Saving...';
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

// Note (UX review should-fix 27, 2026-12-12): encashment saal
// wale select ka auto-submit hata diya hai - keyboard se saal
// badalte hi pehli arrow par form submit ho jata tha. Ab wahan
// saaf "Show" button hai. Yahan change par submit wala handler
// dobara NAHI lagana.
