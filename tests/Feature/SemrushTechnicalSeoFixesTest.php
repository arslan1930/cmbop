<?php

namespace Tests\Feature;

use App\Support\AiCrawlers;
use App\Support\PublicI18n;
use App\Support\RobotsTxt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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

        $currencies = $this->get('/help/currencies');
        $currencies->assertRedirect('/faq#currency');
        $this->assertSame(302, $currencies->status());
    }

    public function test_public_layout_loads_bootstrap_before_flash_toast_conversion(): void
    {
        $html = $this->withSession(['success' => 'Account updated.'])
            ->get('/login')
            ->assertOk()
            ->assertSee('data-slb-flash-toast="success"', false)
            ->getContent();

        $this->assertDoesNotMatchRegularExpression(
            '/bootstrap\.bundle\.min\.js[^>]*\sdefer/',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/sweetalert2\.min\.js[^>]*\sdefer/',
            $html
        );

        $bootstrapPos = strpos($html, 'bootstrap.bundle.min.js');
        $convertPos = strpos($html, "querySelectorAll('[data-slb-flash-toast]')");
        $this->assertNotFalse($bootstrapPos);
        $this->assertNotFalse($convertPos);
        $this->assertLessThan($convertPos, $bootstrapPos);

        foreach (['/register', '/forgot-password'] as $path) {
            $page = $this->get($path)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression(
                '/bootstrap\.bundle\.min\.js[^>]*\sdefer/',
                $page,
                $path
            );
        }
    }

    public function test_unversioned_images_are_not_immutable_year_long(): void
    {
        $htaccess = (string) file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('max-age=2592000', $htaccess);
        $this->assertStringContainsString('ASSET_FINGERPRINTED', $htaccess);
        $this->assertStringContainsString('^/build/', $htaccess);
        $this->assertHtaccessFingerprintsQueryStringAssets($htaccess);

        $css = $this->get('/css/hero.css')->assertOk();
        $this->assertStringContainsString('max-age=2592000', (string) $css->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('immutable', (string) $css->headers->get('Cache-Control'));

        $versioned = $this->get('/css/hero.css?v=9')->assertOk();
        $this->assertStringContainsString('max-age=31536000', (string) $versioned->headers->get('Cache-Control'));
        $this->assertStringContainsString('immutable', (string) $versioned->headers->get('Cache-Control'));

        Storage::fake('public');
        Storage::disk('public')->put('sites/cache-probe.webp', 'fake-webp');
        $image = $this->get('/media/sites/cache-probe.webp')->assertOk();
        $this->assertStringContainsString('max-age=2592000', (string) $image->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('immutable', (string) $image->headers->get('Cache-Control'));

        $fingerprintedImage = $this->get('/media/sites/cache-probe.webp?v=3')->assertOk();
        $this->assertStringContainsString('max-age=31536000', (string) $fingerprintedImage->headers->get('Cache-Control'));
        $this->assertStringContainsString('immutable', (string) $fingerprintedImage->headers->get('Cache-Control'));
    }

    public function test_htaccess_fingerprints_query_string_assets_via_rewrite(): void
    {
        $this->assertHtaccessFingerprintsQueryStringAssets(
            (string) file_get_contents(public_path('.htaccess'))
        );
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

    private function assertHtaccessFingerprintsQueryStringAssets(string $htaccess): void
    {
        $this->assertStringNotContainsString(
            'SetEnvIf Query_String',
            $htaccess,
            'SetEnvIf does not support a Query_String attribute; ?v= fingerprinting must use mod_rewrite.'
        );
        $this->assertStringContainsString('RewriteCond %{QUERY_STRING} (^|&)v=', $htaccess);
        $this->assertStringContainsString(
            'RewriteRule \.(css|js|png|jpe?g|gif|svg|webp|avif|woff2?|ttf|otf|ico)$ - [E=ASSET_FINGERPRINTED:1]',
            $htaccess
        );
        $this->assertStringContainsString('env=ASSET_FINGERPRINTED', $htaccess);
        $this->assertStringContainsString('env=REDIRECT_ASSET_FINGERPRINTED', $htaccess);
        $this->assertStringContainsString('content-library\\.js$', $htaccess);
        $this->assertStringContainsString('private, no-cache, must-revalidate', $htaccess);
        $this->assertStringContainsString('max-age=2592000', $htaccess);
        $this->assertStringContainsString('SetEnvIf Request_URI "^/build/" ASSET_FINGERPRINTED', $htaccess);
        $this->assertStringNotContainsString(
            'expr=%{QUERY_STRING}',
            $htaccess,
            'Header expr= is Apache 2.4 ap_expr; LiteSpeed often ignores unknown Header syntax.'
        );

        $assetOpen = '<FilesMatch "\.(?:css|js|woff2|woff|png|jpe?g|gif|svg|webp|ico|avif)$">';
        $assetStart = strpos($htaccess, $assetOpen);
        $this->assertNotFalse($assetStart, 'Asset FilesMatch must exist.');
        $assetEnd = strpos($htaccess, '</FilesMatch>', $assetStart);
        $this->assertNotFalse($assetEnd);
        $assetBlock = substr($htaccess, $assetStart, $assetEnd - $assetStart);
        $thirtyPos = strpos($assetBlock, 'Header set Cache-Control "public, max-age=2592000"');
        $yearPos = strpos($assetBlock, 'Header set Cache-Control "public, max-age=31536000, immutable" env=ASSET_FINGERPRINTED');
        $redirectYearPos = strpos($assetBlock, 'Header set Cache-Control "public, max-age=31536000, immutable" env=REDIRECT_ASSET_FINGERPRINTED');
        $this->assertNotFalse($thirtyPos, '30-day default must live inside the asset FilesMatch.');
        $this->assertNotFalse($yearPos, '1-year env= header must live inside the asset FilesMatch so FilesMatch cannot overwrite it.');
        $this->assertNotFalse($redirectYearPos);
        $this->assertLessThan($yearPos, $thirtyPos, '30-day default must precede the 1-year env= override inside FilesMatch.');
        $this->assertLessThan($redirectYearPos, $yearPos);

        $afterAsset = substr($htaccess, $assetEnd);
        $this->assertStringContainsString(
            'SetEnvIf Request_URI "^/build/" ASSET_FINGERPRINTED',
            $afterAsset
        );
        $this->assertStringContainsString(
            'Header set Cache-Control "public, max-age=31536000, immutable" env=ASSET_FINGERPRINTED',
            $afterAsset,
            'Outer env= headers must remain for /build/ files FilesMatch does not cover.'
        );
        $this->assertStringContainsString(
            'Header set Cache-Control "public, max-age=31536000, immutable" env=REDIRECT_ASSET_FINGERPRINTED',
            $afterAsset
        );

        $libraryPos = strpos($htaccess, '<FilesMatch "content-library\\.js$">');
        $this->assertNotFalse($libraryPos);
        $this->assertGreaterThan($assetEnd, $libraryPos, 'content-library.js FilesMatch must come last so private no-cache wins.');
        $libraryEnd = strpos($htaccess, '</FilesMatch>', $libraryPos);
        $this->assertNotFalse($libraryEnd);
        $this->assertStringNotContainsString('<FilesMatch', substr($htaccess, $libraryEnd + strlen('</FilesMatch>')));

        $queryPos = strpos($htaccess, 'RewriteCond %{QUERY_STRING} (^|&)v=');
        $frontPos = strpos($htaccess, 'RewriteRule ^ index.php [L,QSA]');
        $this->assertNotFalse($queryPos);
        $this->assertNotFalse($frontPos);
        $this->assertLessThan($frontPos, $queryPos, 'Query-string fingerprint rule must run before the front controller.');

        $pathPattern = '#\.(css|js|png|jpe?g|gif|svg|webp|avif|woff2?|ttf|otf|ico)$#';
        $this->assertMatchesRegularExpression($pathPattern, 'assets/css/hero.css');
        $this->assertMatchesRegularExpression($pathPattern, 'assets/vendor/bootstrap-5.3.0/bootstrap.bundle.min.js');
        $this->assertDoesNotMatchRegularExpression($pathPattern, 'index.php');

        $queryPattern = '#(^|&)v=#';
        $this->assertMatchesRegularExpression($queryPattern, 'v=1796621931');
        $this->assertMatchesRegularExpression($queryPattern, 'foo=1&v=2');
        $this->assertDoesNotMatchRegularExpression($queryPattern, 'nav=1');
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
