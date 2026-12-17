<?php

namespace App\Http\Middleware;

use App\Support\LocaleIndexability;
use App\Support\PublicI18n;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Production security headers. CSP allows the CDN assets the Blade layouts use today.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $csp = implode('; ', [
            "default-src 'self'",
            // Quill (cdn.quilljs.com) powers publisher/admin rich-text editors; Chart.js/SweetAlert via jsDelivr
            // TheWebLink verified-badge: widget.js from theweblink.vercel.app; fetch /api/widget + /api/widget/track
            "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://cdn.quilljs.com https://code.jquery.com https://js.stripe.com https://embed.tawk.to https://*.tawk.to https://theweblink.vercel.app https://www.googletagmanager.com https://*.googletagmanager.com",
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://cdn.quilljs.com https://fonts.googleapis.com https://*.tawk.to",
            "img-src 'self' data: blob: https: https://francesaas.fr https://findstack.com https://productwatch.io https://auraplusplus.com https://postyourstartup.com https://tools.cafe",
            "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://*.tawk.to",
            "connect-src 'self' https://js.stripe.com https://api.stripe.com https://m.stripe.com https://m.stripe.network https://q.stripe.com https://embed.tawk.to https://*.tawk.to wss://*.tawk.to https://theweblink.vercel.app https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com https://*.googletagmanager.com",
            "frame-src 'self' about: https://js.stripe.com https://hooks.stripe.com https://tawk.to https://*.tawk.to https://embed.tawk.to https://www.googletagmanager.com",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self' https://checkout.stripe.com",
            "object-src 'none'",
        ]);

        // Chrome's XML viewer is blocked by a page CSP, so it dumps sitemap
        // text into one line and hides the tags. XML has no scripts to lock down.
        if (! $this->isNonHtmlDocument($response)) {
            $response->headers->set('Content-Security-Policy', trim(preg_replace('/\s+/', ' ', $csp)));
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        if ($request->secure() || app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $first = $request->segment(1);
        $robots = null;
        if (class_exists(PublicI18n::class)
            && method_exists(PublicI18n::class, 'robotsContent')) {
            try {
                $robots = PublicI18n::robotsContent($request);
            } catch (\Throwable) {
                $robots = null;
            }
        }

        if (is_string($robots) && str_contains($robots, 'noindex')) {
            $response->headers->set('X-Robots-Tag', $robots);
        } elseif (in_array($first, [
            'login', 'register', 'forgot-password', 'reset-password', 'feedback',
            'admin', 'advertiser', 'publisher', 'marketing', 'oauth', 'onboard',
            'profile', 'chat', 'notifications', 'billing', 'invoices',
        ], true)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        } elseif (class_exists(LocaleIndexability::class)
            && method_exists(LocaleIndexability::class, 'isThinDuplicate')) {
            try {
                if (LocaleIndexability::isThinDuplicate($request)) {
                    $response->headers->set('X-Robots-Tag', 'noindex, follow');
                }
            } catch (\Throwable) {
            }
        }

        $this->applyStaticAssetCache($request, $response);

        return $response;
    }

    private function applyStaticAssetCache(Request $request, Response $response): void
    {
        if ($response->getStatusCode() !== 200) {
            return;
        }

        $path = $request->path();
        if (! preg_match('#^(css|js|assets|fonts|build|storage|vendor|media)/#', $path)) {
            return;
        }
        if (str_ends_with($path, 'content-library.js')) {
            return;
        }

        $fingerprinted = str_starts_with($path, 'build/')
            || $request->query->has('v');

        if ($fingerprinted) {
            $response->headers->set('Cache-Control', 'public, max-age=31536000, immutable');

            return;
        }

        if (preg_match('/\.(?:css|js|woff2|woff|ttf|otf|eot|png|jpe?g|gif|svg|webp|ico|avif)$/i', $path)) {
            $response->headers->set('Cache-Control', 'public, max-age=2592000');
        }
    }

    private function isNonHtmlDocument(Response $response): bool
    {
        $type = strtolower((string) $response->headers->get('Content-Type'));

        return str_contains($type, 'xml')
            || str_contains($type, 'json')
            || str_contains($type, 'text/plain');
    }
}
