<?php

namespace Tests\Feature;

use App\Support\AiCrawlers;
use App\Support\PublicI18n;
use App\Support\RobotsTxt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SemrushTechnicalSeoFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_robots_txt_allows_css_js_fonts_images_and_named_ai_crawlers(): void
    {
        $txt = $this->get('/robots.txt')->assertOk()->getContent();

        foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot'] as $agent) {
            $this->assertStringContainsString('User-agent: '.$agent, $txt);
        }

        foreach (RobotsTxt::assetAllows() as $path) {
            $this->assertStringContainsString("Allow: {$path}\n", $txt, $path);
        }

        foreach (['/admin/', '/marketing/', '/advertiser/', '/publisher/', '/api/', '/profile', '/chat/'] as $path) {
            $this->assertStringContainsString("Disallow: {$path}\n", $txt, $path);
        }

        $this->assertStringNotContainsString("Disallow: /css/\n", $txt);
        $this->assertStringNotContainsString("Disallow: /js/\n", $txt);
        $this->assertStringNotContainsString("Disallow: /assets/\n", $txt);
        $this->assertSame(
            RobotsTxt::render('https://seolinkbuildings.com'),
            (string) file_get_contents(public_path('robots.txt'))
        );
    }

    public function test_named_ai_crawlers_bypass_laravel_throttle(): void
    {
        foreach (AiCrawlers::agents() as $agent) {
            $request = Request::create('/', 'GET', [], [], [], [
                'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; '.$agent.'/1.0)',
            ]);
            $this->assertTrue(AiCrawlers::shouldBypassThrottle($request), $agent);
        }

        $human = Request::create('/', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/120.0.0.0',
        ]);
        $this->assertFalse(AiCrawlers::shouldBypassThrottle($human));

        Route::get('/__ai-crawler-throttle-probe', fn () => 'ok')->middleware('throttle:2,1');

        $ua = 'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)';
        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders(['User-Agent' => $ua])
                ->get('/__ai-crawler-throttle-probe')
                ->assertOk();
        }

        $browser = ['User-Agent' => 'Mozilla/5.0 Chrome/120.0.0.0'];
        $this->withHeaders($browser)->get('/__ai-crawler-throttle-probe')->assertOk();
        $this->withHeaders($browser)->get('/__ai-crawler-throttle-probe')->assertOk();
        $this->withHeaders($browser)->get('/__ai-crawler-throttle-probe')->assertStatus(429);

        Route::get('/__named-limiter-probe', fn () => 'ok')->middleware('throttle:login');
        $this->get('/__named-limiter-probe')->assertOk();
    }

    public function test_permanent_crawler_redirects_are_301_and_user_state_stays_302(): void
    {
        $permanent = [
            '/help/currencies' => '/faq#currency',
            '/privacy' => '/privacy-policy',
            '/terms' => '/terms-of-services',
            '/terms-of-service' => '/terms-of-services',
            '/terms-and-services' => '/terms-of-services',
            '/de/login' => '/login',
            '/de/register' => '/register',
            '/blog/tag/guest-posts' => '/blog',
            '/de/guest-posts-germany' => '/guest-posts-germany',
        ];

        foreach ($permanent as $from => $to) {
            $this->get($from)->assertRedirect($to);
            $this->assertSame(301, $this->get($from)->status(), $from);
        }

        $this->assertSame(301, $this->get('https://www.seolinkbuildings.com/about')->status());
        $this->assertSame(301, $this->get('https://seolinkbuildings.ch/')->status());
    }

    public function test_user_state_and_auth_guard_redirects_stay_temporary(): void
    {
        $locale = $this->get('/marketplace?locale=de');
        $locale->assertRedirect();
        $this->assertSame(302, $locale->status());
        $this->assertSame('/de/marktplatz', parse_url((string) $locale->headers->get('Location'), PHP_URL_PATH));

        $advertiser = $this->get('/advertiser/dashboard');
        $advertiser->assertRedirect();
        $this->assertSame(302, $advertiser->status());

        $admin = $this->get('/admin/dashboard');
        $admin->assertRedirect();
        $this->assertSame(302, $admin->status());
    }

    public function test_hreflang_uses_regional_codes_skips_noindex_and_omits_israel(): void
    {
        $this->assertSame('de-DE', PublicI18n::hreflang('de'));
        $this->assertSame('fr-FR', PublicI18n::hreflang('fr'));
        $this->assertSame('nl-NL', PublicI18n::hreflang('nl'));
        $this->assertSame('es-ES', PublicI18n::hreflang('es'));
        $this->assertSame('it-IT', PublicI18n::hreflang('it'));
        $this->assertSame('en-GB', PublicI18n::hreflang('en'));
        $this->assertNotContains('il', PublicI18n::supported());
        $this->assertNotContains('he', PublicI18n::supported());

        $html = $this->get('/')->assertOk()->getContent();
        $cluster = $this->hreflangCluster($html);

        $this->assertArrayHasKey('en-GB', $cluster);
        $this->assertArrayHasKey('de-DE', $cluster);
        $this->assertArrayHasKey('de-AT', $cluster);
        $this->assertArrayHasKey('de-CH', $cluster);
        $this->assertArrayHasKey('x-default', $cluster);
        $this->assertSame(url('/'), $cluster['en-GB']);
        $this->assertSame(url('/'), $cluster['x-default']);
        $this->assertArrayNotHasKey('de', $cluster);
        $this->assertArrayNotHasKey('fr', $cluster);
        $this->assertArrayNotHasKey('he', $cluster);
        $this->assertArrayNotHasKey('he-IL', $cluster);
        $this->assertArrayNotHasKey('il', $cluster);

        $login = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('name="robots" content="noindex, nofollow', $login);
        $this->assertSame([], $this->hreflangCluster($login));
    }

    /**
     * @return array<string, string>
     */
    private function hreflangCluster(string $html): array
    {
        preg_match_all(
            '/<link[^>]+rel="alternate"[^>]+hreflang="([^"]+)"[^>]+href="([^"]+)"[^>]*>/i',
            $html,
            $matches,
            PREG_SET_ORDER
        );

        $cluster = [];
        foreach ($matches as $match) {
            $cluster[$match[1]] = $match[2];
        }

        return $cluster;
    }
}
