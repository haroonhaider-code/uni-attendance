{{-- Saanjha footer (Haroon, 2026-12-15 aur 2026-12-16):
     pehle footer kaali patti thi, phir structured navy footer
     bana, lekin Haroon ne kaha poori website ki look bakwaas
     lag rahi hai. Asal wajah do thin: ek, footer bohat bhaari
     aur ooncha tha; do, laptop par purani compiled CSS thi
     jis mein footer ki nayi Tailwind classes (text-slate-300,
     md:flex-row, gradient) thi hi NAHI, is liye footer toota
     hua dikha. Ab footer halka, compact aur safed hai, aur
     is ki CSS isi component ke andar hai taake purani build
     par bhi footer kabhi na toote. Yeh Tailwind ki jagah
     NAHI hai, sirf footer ki hifazat hai; baqi site ke liye
     npm run build phir bhi lazmi hai. Header ka rang NAHI
     badla, scheme wohi sky/slate hai. Naya link ya jhoota
     dawa yahan NAHI lagana, sirf asal campus link hai. --}}
<style>
    .sf-footer{margin-top:auto;background:#fff;border-top:1px solid #e2e8f0;color:#475569;font-size:14px}
    .sf-accent{height:3px;background:linear-gradient(90deg,#075985,#0ea5e9,#075985)}
    .sf-inner{max-width:80rem;margin:0 auto;padding:1.25rem 1rem}
    .sf-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem}
    .sf-brand{display:flex;align-items:center;gap:.75rem;min-width:0}
    .sf-logo{width:2.75rem;height:2.75rem;flex:none;border-radius:.75rem;background:#f8fafc;box-shadow:inset 0 0 0 1px #e2e8f0;padding:.25rem;box-sizing:border-box}
    .sf-logo img{width:100%;height:100%;object-fit:contain;display:block}
    .sf-name{margin:0;font-size:15px;font-weight:700;color:#0f172a;letter-spacing:-.01em}
    .sf-sub{margin:.125rem 0 0;font-size:13px;color:#64748b}
    .sf-note{display:flex;flex-wrap:wrap;align-items:center;gap:.625rem}
    .sf-note p{margin:0;font-size:13px;font-weight:600;color:#334155}
    .sf-link{display:inline-flex;align-items:center;min-height:2rem;padding:.25rem .75rem;border-radius:999px;background:#f0f9ff;color:#0369a1;font-size:13px;font-weight:600;text-decoration:none;box-shadow:inset 0 0 0 1px #bae6fd}
    .sf-link:hover{background:#e0f2fe;color:#075985}
    .sf-link:focus-visible{outline:2px solid #0284c7;outline-offset:2px}
    .sf-bottom{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.375rem 1rem;margin-top:1rem;padding-top:.875rem;border-top:1px solid #f1f5f9;font-size:12px;color:#64748b}
    .sf-bottom p{margin:0}
    @media (max-width:640px){.sf-inner{padding:1rem}.sf-row{align-items:flex-start;flex-direction:column}}
</style>
<footer class="sf-footer">
    <div class="sf-accent" aria-hidden="true"></div>
    <div class="sf-inner">
        <div class="sf-row">
            <div class="sf-brand">
                <span class="sf-logo">
                    <img src="{{ asset('images/fast-nuces-logo.png') }}" alt="FAST NUCES logo" width="44" height="44">
                </span>
                <div>
                    <p class="sf-name">FAST NUCES - CFD Campus</p>
                    <p class="sf-sub">Biometric Attendance System</p>
                </div>
            </div>
            <div class="sf-note">
                <p>For authorised staff use only</p>
                <a class="sf-link" href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener">cfd.nu.edu.pk</a>
            </div>
        </div>
        <div class="sf-bottom">
            <p>&copy; {{ date('Y') }} FAST NUCES - CFD Campus. All rights reserved.</p>
            <x-software-credit />
        </div>
    </div>
</footer>
