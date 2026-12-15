{{-- Software credit (Haroon, 2026-12-06): the developer credit
     lives in ONE place - this component - and BOTH footers use it
     (app layout + guest/login layout). Removing it from one place
     does not remove it from the other. The text is plain and
     straightforward on purpose: no encoding, no obfuscation.
     Honest limit: whoever holds the code can remove any line - 100%
     unremovable is impossible, especially with a public repo. What
     makes removal HARD and DETECTABLE is the guard test
     (SoftwareCreditTest): if the credit disappears from either
     layout, the test suite goes red and everyone knows. --}}
{{-- Rang slate-300 hai kyun ke credit ab dark navy footer ki
     neeche wali patti mein hai (footer redesign 2026-12-15);
     dark par contrast pass karta hai. --}}
<p class="text-xs text-slate-300">Developed by Haroon Haider</p>
