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
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 32px; max-width: 560px; margin: 16px; box-shadow: 0 10px 30px rgba(15, 23, 42, .08); }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { font-size: 14px; line-height: 1.6; color: #475569; }
        code { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 6px; padding: 2px 6px; font-size: 13px; }
        pre { background: #0f172a; color: #e2e8f0; border-radius: 8px; padding: 12px 16px; font-size: 13px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class="card">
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
