{{-- Branded error page ka saanjha hissa (UX review should-fix 24,
     2026-12-12): 403/404/419/500 chaaron yahi istemal karte hain,
     taake har error par FAST NUCES ka naam aur wapas jaane ka
     rasta mile. Pehle Laravel ka khaali default page aata tha
     jis se wapas jaane ka koi link NAHI tha.
     Plain HTML + inline style hai, build-missing page jaisa:
     @vite ya app layout NAHI, warna CSS build ghayab ho to error
     page khud 500 de dega. Exception ka asal message yahan NAHI
     dikhaya jata - andar ki baat bahar NAHI jaani chahiye. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} | Attendance | FAST NUCES CFD</title>
    <link rel="icon" type="image/png" href="{{ asset('images/fast-nuces-logo.png') }}">
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; display: flex; flex-direction: column; min-height: 100vh; }
        main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 16px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-top: 4px solid #0369a1; border-radius: 16px; padding: 32px; max-width: 480px; width: 100%; box-shadow: 0 10px 30px rgba(15, 23, 42, .08); text-align: center; }
        .eyebrow { font-size: 11px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #16498c; margin: 0 0 12px; }
        .code { font-size: 40px; font-weight: 800; color: #0369a1; margin: 0; line-height: 1; }
        h1 { font-size: 20px; margin: 12px 0 8px; }
        p { font-size: 14px; line-height: 1.6; color: #475569; margin: 0 0 20px; }
        .btn { display: inline-block; background: #0369a1; color: #fff; font-size: 14px; font-weight: 600; text-decoration: none; padding: 10px 20px; border-radius: 8px; }
        .btn:hover { background: #075985; }
        .btn:focus { outline: 2px solid #0ea5e9; outline-offset: 2px; }
        footer { background: #0f172a; color: #cbd5e1; text-align: center; font-size: 12px; padding: 24px 16px; }
        footer p { color: #cbd5e1; margin: 0; font-size: 12px; }
    </style>
</head>
<body>
    <main>
        <div class="card">
            <p class="eyebrow">FAST NUCES - CFD Campus &middot; Biometric Attendance</p>
            <p class="code">{{ $code }}</p>
            <h1>{{ $heading }}</h1>
            <p>{{ $message }}</p>
            <a class="btn" href="{{ url('/dashboard') }}">Back to Dashboard</a>
        </div>
    </main>
    <footer>
        <p>FAST NUCES | Chiniot-Faisalabad Campus</p>
        <p style="margin-top:4px;">Developed by Haroon Haider</p>
    </footer>
</body>
</html>
