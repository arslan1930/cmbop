<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\BlogTranslation;
use App\Support\AustrianMoneyLanders;
use App\Support\CuratedBlogCatalog;
use App\Support\GuestPostingGuideBlogPost;
use App\Support\GuestPostsEuropeEnBlogPost;
use App\Support\HowToGetBacklinksBlogPost;
use App\Support\LinkBuildingGuideBlogPost;
use App\Support\LiveLinkChecklistBlogPost;
use App\Support\LocaleIndexability;
use App\Support\LocalizedPublicPath;
use App\Support\PublicI18n;
use App\Support\SponsoredPostGuideBlogPost;
use App\Support\SwissMoneyLanders;
use Database\Seeders\DofollowNofollowAnkertexteBlogSeeder;
use Database\Seeders\LanguageMarketBlogsSeeder;
use Database\Seeders\LinkBuildingGuidesBlogsSeeder;
use Database\Seeders\LiveLinkChecklistBlogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoGscFollowupFixesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{canonical: ?string, robots: ?string}
     */
    private function headTags(string $html): array
    {
        $pick = function (string $pattern) use ($html): ?string {
            return preg_match($pattern, $html, $m) === 1 ? $m[1] : null;
        };

        return [
            'canonical' => $pick('/rel="canonical" href="([^"]+)"/'),
            'robots' => $pick('/name="robots" content="([^"]+)"/'),
        ];
    }

    public function test_unprefixed_localised_blog_slugs_301_to_the_locale_prefix(): void
    {
        $this->seed(LinkBuildingGuidesBlogsSeeder::class);
        $this->seed(DofollowNofollowAnkertexteBlogSeeder::class);

        $redirects = [
            '/blog/linkaufbau-strategien' => '/de/blog/linkaufbau-strategien',
            '/blog/was-ist-ein-gastbeitrag' => '/de/blog/was-ist-ein-gastbeitrag',
            '/blog/was-sind-backlinks' => '/de/blog/was-sind-backlinks',
            '/blog/dofollow-vs-nofollow-ankertext' => '/de/blog/dofollow-vs-nofollow-ankertext',
            '/blog/guide-netlinking' => '/fr/blog/guide-netlinking',
            '/blog/guide-guest-posting' => '/fr/blog/guide-guest-posting',
            '/blog/articles-sponsorises-guide' => '/fr/blog/articles-sponsorises-guide',
            '/blog/comment-obtenir-des-backlinks' => '/fr/blog/comment-obtenir-des-backlinks',
            '/blog/linkbuilding-gids' => '/nl/blog/linkbuilding-gids',
            '/blog/gastbloggen-gids' => '/nl/blog/gastbloggen-gids',
            '/blog/gesponsorde-posts-gids' => '/nl/blog/gesponsorde-posts-gids',
            '/blog/hoe-krijg-je-backlinks' => '/nl/blog/hoe-krijg-je-backlinks',
        ];

        foreach ($redirects as $from => $to) {
            $this->get($from)->assertRedirect($to);
            $this->assertSame(301, $this->get($from)->status(), $from);
        }
    }

    public function test_related_posts_on_german_blog_keep_the_locale_prefix(): void
    {
        $this->seed(LinkBuildingGuidesBlogsSeeder::class);

        $html = $this->get('/de/blog/linkaufbau-strategien')->assertOk()->getContent();
        $guest = GuestPostingGuideBlogPost::translations()['de']['slug'];
        $backlinks = HowToGetBacklinksBlogPost::translations()['de']['slug'];
        $sponsored = SponsoredPostGuideBlogPost::translations()['de']['slug'];

        foreach ([$guest, $backlinks, $sponsored] as $slug) {
            $this->assertStringContainsString('/de/blog/'.$slug, $html, $slug);
            $this->assertStringNotContainsString('href="/blog/'.$slug.'"', $html, $slug);
        }
    }

    public function test_rewrite_catalog_links_prefixes_localised_slugs(): void
    {
        $this->seed(LinkBuildingGuidesBlogsSeeder::class);

        $html = CuratedBlogCatalog::rewriteCatalogLinks(
            '<p><a href="/blog/linkaufbau-strategien">DE</a> <a href="/blog/guide-netlinking">FR</a> <a href="/blog/linkbuilding-gids">NL</a></p>'
        );

        $this->assertStringContainsString('/de/blog/linkaufbau-strategien', $html);
        $this->assertStringContainsString('/fr/blog/guide-netlinking', $html);
        $this->assertStringContainsString('/nl/blog/linkbuilding-gids', $html);
        $this->assertStringNotContainsString('href="/blog/linkaufbau-strategien"', $html);
    }

    public function test_english_posts_link_to_prefixed_german_twins(): void
    {
        $this->seed(LiveLinkChecklistBlogSeeder::class);
        $this->seed(LanguageMarketBlogsSeeder::class);

        $live = $this->get('/blog/'.LiveLinkChecklistBlogPost::SLUG)->assertOk()->getContent();
        $this->assertStringContainsString('/de/blog/gastbeitraege-kaufen-europa-publisher-sites-richtig-waehlen', $live);
        $this->assertStringContainsString('/de/blog/backlinks-aufbauen-die-echte-rankings-erzielen-nicht-nur-zahlen', $live);
        $this->assertStringNotContainsString('href="/blog/gastbeitraege-kaufen-europa-publisher-sites-richtig-waehlen"', $live);

        $europe = $this->get('/blog/'.GuestPostsEuropeEnBlogPost::SLUG)->assertOk()->getContent();
        $this->assertStringContainsString('/de/blog/gastbeitraege-kaufen-europa-publisher-sites-richtig-waehlen', $europe);
    }

    public function test_paginated_blog_indexes_are_index_follow_with_self_canonical(): void
    {
        for ($i = 1; $i <= 13; $i++) {
            $blog = Blog::factory()->published()->create([
                'title' => 'Followup Post '.$i,
                'slug' => 'followup-post-'.$i,
            ]);
            BlogTranslation::create([
                'blog_id' => $blog->id,
                'locale' => 'en',
                'title' => 'Followup Post '.$i,
                'slug' => 'followup-post-'.$i,
                'excerpt' => 'Excerpt',
                'content' => '<p>Body</p>',
                'is_published' => true,
            ]);
        }

        foreach (['/blog?page=2', '/de/blog?page=2'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $tags = $this->headTags($html);
            $this->assertStringStartsWith('index, follow', (string) $tags['robots'], $path);
            $this->assertStringContainsString('?page=2', (string) $tags['canonical'], $path);
            $this->assertStringContainsString('rel="prev"', $html, $path);
            $this->assertStringNotContainsString('hreflang="de"', $html, $path);
        }
    }

    public function test_home_pages_do_not_emit_search_action(): void
    {
        foreach (['/', '/de', '/us', '/gr'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertStringNotContainsString('"@type":"SearchAction"', $html, $path);
            $this->assertStringNotContainsString('search_term_string', $html, $path);
            $this->assertStringContainsString('"@type":"WebSite"', $html, $path);
        }
    }

    public function test_locale_marketplace_tabs_skip_the_link_insertion_301(): void
    {
        foreach (['/marketplace', '/de/marktplatz', '/fr/marche', '/es/mercado'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('/link-insertion', $html, $path);
            $this->assertDoesNotMatchRegularExpression('#href="[^"]*/(de|fr|nl|es|it|pt|at|ch)/link-insertion"#', $html, $path);
        }
    }

    public function test_empty_locale_nav_blog_points_at_english_index(): void
    {
        foreach (['es', 'pt', 'ro', 'gr', 'dk', 'se', 'no', 'bg', 'hu', 'ee', 'pl'] as $locale) {
            $this->assertSame(url('/blog'), PublicI18n::blogIndexUrl($locale), $locale);
        }

        $html = $this->get('/es')->assertOk()->getContent();
        $this->assertStringContainsString('href="'.url('/blog').'"', $html);
        $this->assertStringNotContainsString('href="'.url('/es/blog').'"', $html);
    }

    public function test_sitemaps_emit_real_lastmod_on_locs_and_index(): void
    {
        $index = $this->get('/sitemap.xml')->assertOk()->getContent();
        foreach (['en', 'de', 'es', 'pt', 'at', 'ch', 'ro', 'gr', 'pl'] as $locale) {
            $this->assertMatchesRegularExpression(
                '#<loc>[^<]*sitemap-'.$locale.'\.xml</loc>\s*<lastmod>\d{4}-\d{2}-\d{2}T#',
                $index,
                $locale
            );
        }

        foreach (['es', 'pt', 'ro', 'pl'] as $locale) {
            $xml = $this->get('/sitemap-'.$locale.'.xml')->assertOk()->getContent();
            $this->assertMatchesRegularExpression('#<loc>[^<]+</loc>\s*<lastmod>\d{4}-\d{2}-\d{2}T#', $xml, $locale);
        }
    }

    public function test_noindex_locale_stubs_are_self_canonical(): void
    {
        $paths = [
            LocalizedPublicPath::publicPath('contact', 'ro'),
            LocalizedPublicPath::publicPath('marketplace', 'gr'),
            '/us/about',
            '/pt/sobre-nos',
        ];

        foreach ($paths as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $tags = $this->headTags($html);
            $this->assertSame(url($path), $tags['canonical'], $path);
            $this->assertSame('noindex, follow', $tags['robots'], $path);
            $this->assertStringNotContainsString('rel="alternate" hreflang=', $html, $path);
        }
    }

    public function test_at_and_ch_consolidated_pages_canonical_to_de_and_leave_sitemaps(): void
    {
        $slugs = ['preise', 'agenturen', 'digital-pr', 'niche-edits', 'backlinks-kaufen'];

        foreach (['at', 'ch'] as $locale) {
            foreach ($slugs as $slug) {
                $html = $this->get('/'.$locale.'/'.$slug)->assertOk()->getContent();
                $tags = $this->headTags($html);
                $this->assertSame(url('/de/'.$slug), $tags['canonical'], $locale.' '.$slug);
                $this->assertSame('noindex, follow', $tags['robots'], $locale.' '.$slug);
                $this->assertStringNotContainsString('hreflang="de-AT"', $html, $locale.' '.$slug);
                $this->assertStringNotContainsString('hreflang="de-CH"', $html, $locale.' '.$slug);
            }
        }

        $atXml = $this->get('/sitemap-at.xml')->assertOk()->getContent();
        $chXml = $this->get('/sitemap-ch.xml')->assertOk()->getContent();
        foreach ($slugs as $slug) {
            $this->assertStringNotContainsString('/at/'.$slug.'</loc>', $atXml, $slug);
            $this->assertStringNotContainsString('/ch/'.$slug.'</loc>', $chXml, $slug);
        }
        $this->assertStringContainsString('/at/marktplatz', $atXml);
        $this->assertStringContainsString('/at/gastbeitrag-kaufen', $atXml);
        $this->assertStringContainsString('/ch/marktplatz', $chXml);
        $this->assertStringContainsString('/ch/gastbeitrag-kaufen', $chXml);

        $dePreise = $this->get('/de/preise')->assertOk()->getContent();
        $this->assertStringNotContainsString('hreflang="de-AT"', $dePreise);
        $this->assertStringNotContainsString('hreflang="de-CH"', $dePreise);
        $this->assertStringContainsString('hreflang="de-DE"', $dePreise);

        $deHome = $this->get('/de')->assertOk()->getContent();
        $this->assertStringContainsString('hreflang="de-AT"', $deHome);
        $this->assertStringContainsString('hreflang="de-CH"', $deHome);

        foreach (AustrianMoneyLanders::slugs() as $slug) {
            if (LocaleIndexability::consolidatesToGerman('at', $slug)) {
                continue;
            }
            $this->get('/at/'.$slug)->assertOk()->assertSee('rel="canonical" href="'.url('/at/'.$slug).'"', false);
        }
        foreach (SwissMoneyLanders::slugs() as $slug) {
            if (LocaleIndexability::consolidatesToGerman('ch', $slug)) {
                continue;
            }
            $this->get('/ch/'.$slug)->assertOk()->assertSee('rel="canonical" href="'.url('/ch/'.$slug).'"', false);
        }
    }

    public function test_link_building_guide_uses_the_benefit_title_and_meta(): void
    {
        $this->seed(LinkBuildingGuidesBlogsSeeder::class);

        $payload = LinkBuildingGuideBlogPost::payload();
        $this->assertSame('Build Authority With Links That Last', $payload['meta_title']);
        $this->assertSame(
            'Learn how to earn durable backlinks, choose tactics that last, and measure authority so your SEO campaign compounds instead of chasing volume.',
            $payload['meta_description']
        );
        $this->assertLessThanOrEqual(60, mb_strlen($payload['meta_title'].' — SEOLinkBuildings'));
        $this->assertLessThanOrEqual(155, mb_strlen((string) $payload['meta_description']));

        $html = $this->get('/blog/link-building-guide')->assertOk()->getContent();
        $this->assertStringContainsString('Build Lasting Authority With a Practical Link Building Plan', $html);
        $this->assertStringContainsString('Build Authority With Links That Last — SEOLinkBuildings', $html);
        $this->assertStringContainsString($payload['meta_description'], $html);
        $this->assertStringNotContainsString('Link Building Guide: A Practical SEO Strategy for Building Authority', $html);
    }
}
