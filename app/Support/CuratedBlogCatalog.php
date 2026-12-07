<?php

namespace App\Support;

use App\Models\Blog;
use Illuminate\Support\Facades\Schema;

/**
 * Single registry of code-defined pillar posts (slugs + FAQ payloads).
 */
class CuratedBlogCatalog
{
    /**
     * @return list<class-string>
     */
    public static function postClasses(): array
    {
        return [
            BacklinksAufbauenBlogPost::class,
            GastbeitraegeEuropaBlogPost::class,
            DofollowNofollowAnkertexteBlogPost::class,
            LiveLinkChecklistBlogPost::class,
            AdvertiserPlatformGuideBlogPost::class,
            PublisherPlatformGuideBlogPost::class,
            ChoosePublisherSiteBlogPost::class,
            WalletEscrowRefundsBlogPost::class,
            LiveLinkRemovedBlogPost::class,
            GuestPostBriefBlogPost::class,
            MarketplaceVsOutreachBlogPost::class,
            AiAeoGuestPostsBlogPost::class,
            GuestPostsEuropeEnBlogPost::class,
            DofollowNofollowAnchorsEnBlogPost::class,
            AdvertiserGuideDeBlogPost::class,
            PublisherGuideDeBlogPost::class,
            AcheterGuestPostsFrBlogPost::class,
            ChoisirEditeurFrBlogPost::class,
            GastpostsKopenNlBlogPost::class,
            UitgeversKiezenNlBlogPost::class,
            GuestPostsUkUsBlogPost::class,
            HowToPriceYourSiteBlogPost::class,
            WhySitesGetRejectedBlogPost::class,
            FasterPublisherPayoutsBlogPost::class,
            HowToGetBacklinksBlogPost::class,
            GuestPostingGuideBlogPost::class,
            SponsoredPostGuideBlogPost::class,
            LinkBuildingGuideBlogPost::class,
        ];
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        $slugs = [];

        foreach (self::postClasses() as $class) {
            try {
                if (! class_exists($class) || ! defined($class.'::SLUG')) {
                    continue;
                }
                $slugs[] = $class::SLUG;
            } catch (\Throwable) {
                continue;
            }
        }

        return $slugs;
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public static function faqForSlug(?string $slug): array
    {
        if ($slug === null || $slug === '') {
            return [];
        }

        foreach (self::postClasses() as $class) {
            try {
                if (! class_exists($class) || ! defined($class.'::SLUG') || $class::SLUG !== $slug) {
                    continue;
                }
                if (! method_exists($class, 'faqItems')) {
                    return [];
                }

                $items = $class::faqItems();
                if (! is_array($items)) {
                    return [];
                }

                // Live FAQ schema still comes from PHP; scrub grant promises when Disable is on.
                return array_map(static function ($item) {
                    if (! is_array($item)) {
                        return $item;
                    }
                    if (isset($item['answer']) && is_string($item['answer'])
                        && class_exists(WelcomeBonusCopy::class)
                        && method_exists(WelcomeBonusCopy::class, 'scrubGrantAdvertisingHtml')) {
                        $item['answer'] = WelcomeBonusCopy::scrubGrantAdvertisingHtml($item['answer']);
                    }
                    if (isset($item['text']) && is_string($item['text'])
                        && class_exists(WelcomeBonusCopy::class)
                        && method_exists(WelcomeBonusCopy::class, 'scrubGrantAdvertisingHtml')) {
                        $item['text'] = WelcomeBonusCopy::scrubGrantAdvertisingHtml($item['text']);
                    }

                    return $item;
                }, $items);
            } catch (\Throwable) {
                continue;
            }
        }

        return [];
    }

    /**
     * Pillar FAQ is keyed by catalog slug. Public pages must not look up
     * a renamed / uniquified translation slug or blogs.slug alone.
     *
     * @return list<array{question: string, answer: string}>
     */
    public static function faqForBlog(Blog $blog, ?string $resolvedSlug = null): array
    {
        if (filled($blog->curated_key)) {
            return self::faqForSlug((string) $blog->curated_key);
        }

        // Legacy unkeyed pillar only. A custom post that reused a catalog
        // slug must not inherit that pillar's FAQ schema.
        if ($blog->manually_edited_at) {
            return [];
        }

        foreach (array_unique(array_filter([$blog->slug, $resolvedSlug])) as $slug) {
            $items = self::faqForSlug(is_string($slug) ? $slug : null);
            if ($items !== []) {
                return $items;
            }
        }

        return [];
    }

    /**
     * Point hardcoded /blog/{catalog-slug} links at the live pillar slug
     * with that translation's locale prefix.
     */
    public static function rewriteCatalogLinks(?string $html): string
    {
        $html = (string) $html;
        if ($html === '' || ! str_contains($html, '/blog/')) {
            return $html;
        }

        $html = self::rewritePillarSlugs($html);

        return self::prefixLocalizedBlogHrefs($html);
    }

    private static function rewritePillarSlugs(string $html): string
    {
        try {
            if (! Schema::hasTable('blogs') || ! Schema::hasColumn('blogs', 'curated_key')) {
                return $html;
            }

            $locale = function_exists('public_locale') ? public_locale() : 'en';
            $pillars = Blog::published()
                ->whereNotNull('curated_key')
                ->where('curated_key', '!=', '')
                ->with(['translations' => function ($query) {
                    $query->where('is_published', true);
                }])
                ->get();

            $map = [];
            foreach ($pillars as $pillar) {
                $catalog = (string) $pillar->curated_key;
                if ($catalog === '') {
                    continue;
                }
                $translation = $pillar->displayTranslation($locale, 'en');
                $live = $translation?->slug ?: $pillar->slug;
                $liveLocale = $translation?->locale ?: $locale;
                if (is_string($live) && $live !== '' && strcasecmp($live, $catalog) !== 0) {
                    $map[$catalog] = [
                        'slug' => $live,
                        'locale' => is_string($liveLocale) && $liveLocale !== '' ? $liveLocale : 'en',
                    ];
                }
            }
        } catch (\Throwable) {
            return $html;
        }

        if ($map === []) {
            return $html;
        }

        $from = [];
        foreach (array_keys($map) as $catalogSlug) {
            if (! is_string($catalogSlug) || $catalogSlug === '') {
                continue;
            }
            $from[] = preg_quote($catalogSlug, '~');
        }
        if ($from === []) {
            return $html;
        }

        $prefixed = (class_exists(PublicI18n::class) && method_exists(PublicI18n::class, 'prefixed'))
            ? PublicI18n::prefixed()
            : [];
        $locales = implode('|', array_map(
            static fn (string $locale): string => preg_quote($locale, '~'),
            $prefixed
        ));
        if ($locales === '') {
            $locales = 'en';
        }

        $rewritten = preg_replace_callback(
            '~(?<![:\w.-])((?:https?://[^"\'\s>]+)?)((?:/(?:'.$locales.'))?)(/blog/)('.implode('|', $from).')(/)?(?=["\'?#\s>]|$)~i',
            static function (array $matches) use ($map): string {
                $absolute = $matches[1];
                if ($absolute !== '') {
                    $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
                    $linkHost = parse_url($absolute, PHP_URL_HOST);
                    if (! is_string($appHost) || $appHost === ''
                        || ! is_string($linkHost) || strcasecmp($appHost, $linkHost) !== 0) {
                        return $matches[0];
                    }
                }

                $catalog = $matches[4];
                $target = $map[$catalog] ?? null;
                foreach ($map as $fromSlug => $to) {
                    if (strcasecmp((string) $fromSlug, $catalog) === 0) {
                        $target = $to;
                        break;
                    }
                }
                if (! is_array($target)) {
                    return $matches[0];
                }

                $public = (string) ($target['slug'] ?? $catalog);
                $liveLocale = (string) ($target['locale'] ?? 'en');
                $prefix = '';
                if (class_exists(PublicI18n::class) && method_exists(PublicI18n::class, 'isPrefixed')
                    && PublicI18n::isPrefixed($liveLocale)) {
                    $prefix = '/'.$liveLocale;
                }

                return $matches[1].$prefix.$matches[3].$public.($matches[5] ?? '');
            },
            $html
        );

        return is_string($rewritten) ? $rewritten : $html;
    }

    /**
     * /blog/{localised-slug} without a locale prefix 301s. Prefix with the
     * translation's own locale so related/in-content links are one hop.
     */
    private static function prefixLocalizedBlogHrefs(string $html): string
    {
        try {
            if (! Schema::hasTable('blog_translations')) {
                return $html;
            }

            $rows = \App\Models\BlogTranslation::query()
                ->where('is_published', true)
                ->where('locale', '!=', 'en')
                ->get(['slug', 'locale']);
        } catch (\Throwable) {
            return $html;
        }

        $slugLocales = [];
        foreach ($rows as $row) {
            $slug = strtolower(trim((string) $row->slug));
            $locale = strtolower(trim((string) $row->locale));
            if ($slug === '' || $locale === '' || $locale === 'en') {
                continue;
            }
            if (class_exists(PublicI18n::class) && method_exists(PublicI18n::class, 'isPrefixed')
                && ! PublicI18n::isPrefixed($locale)) {
                continue;
            }
            $slugLocales[$slug] = $locale;
        }
        if ($slugLocales === []) {
            return $html;
        }

        $prefixed = (class_exists(PublicI18n::class) && method_exists(PublicI18n::class, 'prefixed'))
            ? PublicI18n::prefixed()
            : [];
        $localeAlt = implode('|', array_map(
            static fn (string $locale): string => preg_quote($locale, '~'),
            $prefixed
        ));
        if ($localeAlt === '') {
            return $html;
        }

        $from = [];
        foreach (array_keys($slugLocales) as $slug) {
            $from[] = preg_quote($slug, '~');
        }

        $rewritten = preg_replace_callback(
            '~(?<![:\w.-])((?:https?://[^"\'\s>]+)?)(?!/(?:'.$localeAlt.'))(/blog/)('.implode('|', $from).')(/)?(?=["\'?#\s>]|$)~i',
            static function (array $matches) use ($slugLocales): string {
                $absolute = $matches[1];
                if ($absolute !== '') {
                    $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
                    $linkHost = parse_url($absolute, PHP_URL_HOST);
                    if (! is_string($appHost) || $appHost === ''
                        || ! is_string($linkHost) || strcasecmp($appHost, $linkHost) !== 0) {
                        return $matches[0];
                    }
                }

                $slug = strtolower((string) $matches[3]);
                $locale = $slugLocales[$slug] ?? null;
                if (! is_string($locale) || $locale === '') {
                    return $matches[0];
                }

                return $matches[1].'/'.$locale.$matches[2].$matches[3].($matches[4] ?? '');
            },
            $html
        );

        return is_string($rewritten) ? $rewritten : $html;
    }
}
