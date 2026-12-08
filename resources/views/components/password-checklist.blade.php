{{-- Live password checklist (Haroon, 2026-12-06): a tick/cross next
     to each rule, updating as the user types. The three rules are
     EXACTLY the server-side rule - Password::min(12)->letters()
     ->numbers() - nothing more: no uppercase, no special character
     (Haroon confirmed 2026-12-06 17:47, rule stays as-is).
     Usage: <x-password-checklist input="password" /> where "password"
     is the id of the password input this checklist watches. --}}
@props(['input'])

<ul id="password-checklist-{{ $input }}" class="mt-2 space-y-1 text-sm" aria-live="polite">
    <li data-rule="length" class="flex items-center gap-2 text-slate-500">
        <span class="check-mark inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold" aria-hidden="true">✗</span>
        <span>At least 12 characters</span>
    </li>
    <li data-rule="letter" class="flex items-center gap-2 text-slate-500">
        <span class="check-mark inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold" aria-hidden="true">✗</span>
        <span>At least one letter</span>
    </li>
    <li data-rule="number" class="flex items-center gap-2 text-slate-500">
        <span class="check-mark inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold" aria-hidden="true">✗</span>
        <span>At least one number</span>
    </li>
</ul>
<script nonce="{{ $cspNonce ?? '' }}">
    (function () {
        var input = document.getElementById(@json($input));
        var list = document.getElementById('password-checklist-' + @json($input));
        if (!input || !list) return;
        function check() {
            var value = input.value || '';
            var results = {
                length: value.length >= 12,
                letter: /[A-Za-z]/.test(value),
                number: /[0-9]/.test(value),
            };
            list.querySelectorAll('[data-rule]').forEach(function (item) {
                var ok = results[item.getAttribute('data-rule')];
                var mark = item.querySelector('.check-mark');
                mark.textContent = ok ? '✓' : '✗';
                mark.classList.toggle('bg-emerald-100', ok);
                mark.classList.toggle('text-emerald-700', ok);
                mark.classList.toggle('bg-slate-100', !ok);
                item.classList.toggle('text-emerald-700', ok);
                item.classList.toggle('text-slate-500', !ok);
            });
        }
        input.addEventListener('input', check);
        check();
    })();
</script>
