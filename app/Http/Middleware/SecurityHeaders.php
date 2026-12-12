<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers (Haroon, 2026-12-06 - G1, research doc).
 *
 * Har page ke response par OWASP headers lagata hai - browser ko
 * batata hai ke page ko frame mein na khole (clickjacking), MIME
 * sniffing na kare, aur sirf apni site se resources load kare.
 *
 * CSP (Q1 fix, 2026-12-08): script-src mein ab na 'unsafe-inline'
 * hai na 'unsafe-eval'. Teen cheezein yeh mumkin banati hain:
 * (1) Alpine CSP build (@alpinejs/csp, resources/js/app.js) jo
 * expressions ko eval ke baghair chalata hai; (2) har request par
 * ek naya nonce jo @vite assets aur saare inline <script> blocks
 * par lagta hai; (3) saare inline onclick/onsubmit handlers ki
 * jagah data-* attributes + app.js mein ek delegated handler.
 * object-src 'none' bhi lagaya gaya hai (pehle default-src 'self'
 * par girta tha - plugin/object load ab bilkul band hai).
 *
 * style-src mein 'unsafe-inline' abhi bhi hai - jaan boojh kar:
 * views mein 90 se zyada inline style="..." attributes hain aur
 * style attribute par nonce NAHI lagta, is liye unhein hatana
 * alag bara kaam hai. Style injection se script NAHI chalti, is
 * liye script execution ka rasta phir bhi band hai.
 *
 * HSTS sirf HTTPS request par bheja jata hai - HTTP laptop par
 * HSTS bhejna browser ko HTTPS force kar dega aur laptop login
 * toot jayega. Server par (HTTPS) yeh hamesha lagta hai.
 *
 * Yeh sirf headers lagata hai - kisi route ko protect NAHI karta;
 * authorization gates/controllers ki hai. Headers ke bawajood
 * galat gate khula rahe to data khula hai.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Har request ka apna nonce - ek page ka nonce doosre page
        // par NAHI chalta, aur guess NAHI ho sakta. Vite ko bhi
        // yahi nonce diya jata hai taake @vite wale script/link
        // tags par khud nonce lag jaye; views mein $cspNonce se
        // inline <script> blocks par lagta hai.
        $nonce = base64_encode(random_bytes(16));
        Vite::useCspNonce($nonce);
        view()->share('cspNonce', $nonce);

        $response = $next($request);

        return self::apply($request, $response, $nonce);
    }

    /**
     * Headers lagao, jo pehle se maujood ho usay na chhedo.
     *
     * Fresh-start fix (Team 1, 2026-12-12): exception wale
     * responses (404 dotfile/galat URL, 403, 419 CSRF, 500) par
     * headers ghayab thay, kyun ke exception middleware ke
     * $next() se bahar nikal jata hai aur neeche wala code chalta
     * hi nahi. bootstrap/app.php ka exceptions->respond() callback
     * ab in responses par bhi yahi method chalata hai. Yeh sirf
     * headers jodta hai, status ya body nahi badalta, aur maujood
     * header ko overwrite nahi karta.
     */
    public static function apply(Request $request, Response $response, ?string $nonce = null): Response
    {
        $nonce ??= base64_encode(random_bytes(16));

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'",
        ];

        if ($request->secure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
