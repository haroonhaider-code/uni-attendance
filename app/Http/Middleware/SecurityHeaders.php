<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers (Haroon, 2026-12-06 — G1, research doc).
 *
 * Har page ke response par OWASP headers lagata hai — browser ko
 * batata hai ke page ko frame mein na khole (clickjacking), MIME
 * sniffing na kare, aur sirf apni site se resources load kare.
 *
 * CSP 'unsafe-inline' + 'unsafe-eval' ke saath hai — jaan boojh
 * kar: app mein inline Alpine/Blade scripts hain, aur Alpine har
 * expression (jaise x-data "open") ko new Function() se chalata
 * hai — 'unsafe-eval' ke baghair browser har Alpine component
 * (dropdown, accordion, password checklist) ko rok deta hai aur
 * nav bilkul kaam nahi karta. Sakht CSP (Alpine CSP build,
 * nonces, unsafe-inline/unsafe-eval hatana) alag kaam hai — yeh
 * fix sirf dropdowns wapas chalata hai, posture nahi badalta.
 * Phir bhi default-src 'self' + frame-ancestors 'self' bahut
 * kuch band kar deta hai.
 *
 * HSTS sirf HTTPS request par bheja jata hai — HTTP laptop par
 * HSTS bhejna browser ko HTTPS force kar dega aur laptop login
 * toot jayega. Server par (HTTPS) yeh hamesha lagta hai.
 *
 * Yeh sirf headers lagata hai — kisi route ko protect NAHI karta;
 * authorization gates/controllers ki hai. Headers ke bawajood
 * galat gate khula rahe to data khula hai.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'");

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
