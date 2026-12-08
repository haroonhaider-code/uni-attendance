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

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'");

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
