{{-- Friendly error page for a missing Vite build (IT fix, Role Testing).
     Plain HTML only — deliberately NO @vite and NO x-app-layout here:
     the app layout itself calls @vite(), so using it would throw the
     same ViteManifestNotFoundException again and loop back to a 500. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CSS build missing | FAST NUCES CFD</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; display: flex; min-height: 100vh; align-items: center; justify-content: center; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-top: 4px solid #0284c7; border-radius: 16px; padding: 32px; max-width: 560px; margin: 16px; box-shadow: 0 10px 30px rgba(15, 23, 42, .08); }
        .eyebrow { font-size: 11px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #16498c; margin: 0 0 12px; }
        .icon { width: 48px; height: 48px; border-radius: 9999px; background: #fef3c7; display: flex; align-items: center; justify-content: center; margin-bottom: 16px; }
        .icon svg { width: 24px; height: 24px; }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { font-size: 14px; line-height: 1.6; color: #475569; }
        code { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 6px; padding: 2px 6px; font-size: 13px; }
        pre { background: #0f172a; color: #e2e8f0; border-radius: 8px; padding: 12px 16px; font-size: 13px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#b45309" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
        <p class="eyebrow">FAST NUCES &mdash; CFD Campus &middot; Biometric Attendance</p>
        @if($hot ?? false)
        <h1>Vite dev server is not running</h1>
        <p>A stale <code>public/hot</code> file (left behind by a dead <code>npm run dev</code> server) is telling the app to load assets from the dev server at <code>127.0.0.1:5173</code> — but no dev server is running. The app itself is fine; do <strong>not</strong> re-run <code>npm run build</code> for this:</p>
        <pre>rm -f public/hot</pre>
        <p>Then reload this page. (Or start the dev server instead: <code>npm run dev</code>.) If you deploy with a production build, <code>public/hot</code> must not exist — see DEPLOY.md &sect;5.</p>
        @else
        <h1>CSS build missing - run npm run build</h1>
        <p>The app&rsquo;s compiled CSS/JS (<code>public/build/manifest.json</code>) is missing.
        This folder is gitignored, so a fresh clone has no build until the frontend is compiled.
        The app itself is fine &mdash; it just needs its assets built once per deploy:</p>
        <pre>npm install
npm run build</pre>
        <p>Then reload this page. If the build itself fails, check that Node.js 20+ is installed
        (<code>node -v</code>; see <code>package.json</code> &ldquo;engines&rdquo;) and re-run the build.
        FAST NUCES &mdash; CFD Campus, Biometric Attendance System.</p>
        @endif
    </div>
</body>
</html>
