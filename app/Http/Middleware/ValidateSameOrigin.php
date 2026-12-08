<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Same-origin check, defence-in-depth (red-team R22, 2026-12-09).
 *
 * CSRF token akele kaafi nahi tha: valid token ke saath foreign
 * Origin wali POST bhi chal gayi thi (default Laravel behaviour).
 * Yeh middleware token ki jagah NAHI leta - token check waisa hi
 * chalta hai - sirf doosri parat hai: state-changing request par
 * agar browser ne Origin ya Referer bheja hai to woh isi host ka
 * hona chahiye, warna 403.
 *
 * Yeh middleware kabhi NAHI rokta:
 * - safe methods (GET, HEAD, OPTIONS) - sirf likhne wali requests
 *   check hoti hain;
 * - /iclock/* ADMS routes - K40 device Origin nahi bhejta, aur
 *   device ki auth serial/IP/comm-key se hoti hai, Origin se nahi;
 * - requests jin mein Origin aur Referer dono na hon (curl, device,
 *   non-browser client) - bina header ke rokna jaiz flows tor dega.
 */
class ValidateSameOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        if ($request->is('iclock/*')) {
            return $next($request);
        }

        $origin = $request->headers->get('Origin') ?: $request->headers->get('Referer');
        if (! is_string($origin) || $origin === '') {
            return $next($request);
        }

        $host = parse_url($origin, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return $next($request);
        }

        if (strtolower($host) !== strtolower($request->getHost())) {
            abort(403, 'Cross-origin request refused.');
        }

        return $next($request);
    }
}
