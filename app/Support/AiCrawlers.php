<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Search / answer-engine crawlers the public site must not throttle or block.
 * Hostinger's CDN (hcdn) may still 429 GPTBot at the edge — that is outside
 * this app.
 */
class AiCrawlers
{
    /**
     * User-agent tokens that must never be rate-limited by Laravel.
     *
     * @return list<string>
     */
    public static function agents(): array
    {
        return [
            'GPTBot',
            'OAI-SearchBot',
            'ChatGPT-User',
            'PerplexityBot',
            'ClaudeBot',
            'Google-Extended',
            'Applebot-Extended',
            'CCBot',
        ];
    }

    public static function shouldBypassThrottle(Request $request): bool
    {
        $ua = (string) $request->userAgent();
        if ($ua === '') {
            return false;
        }

        foreach (self::agents() as $agent) {
            if ($agent !== '' && stripos($ua, $agent) !== false) {
                return true;
            }
        }

        return false;
    }
}
