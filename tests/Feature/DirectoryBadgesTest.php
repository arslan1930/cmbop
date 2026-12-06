<?php

namespace Tests\Feature;

use Tests\TestCase;

class DirectoryBadgesTest extends TestCase
{
    private const FINDSTACK_SNIPPET = '<a target="_blank" rel="noopener" href="https://findstack.com/products/seolinkbuildings/reviews"><img alt="SEOLinkBuildings on Findstack" width="180" height="56" src="https://findstack.com/badges/seolinkbuildings.svg" loading="lazy" /></a>';

    private const PRODUCTWATCH_SNIPPET = '<a href="https://productwatch.io/products/seolinkbuildings?utm_source=badge" target="_blank"><img src="https://productwatch.io/backend/api/v1/badge/featured?productId=461bc10a-1844-4e36-9ea7-00d537401124&darkMode=false" alt="SEOLinkBuildings" style="max-width: 250px;" /></a>';

    private const AURA_HREF = 'https://auraplusplus.com/projects/seolinkbuildings';

    private const AURA_SNIPPET = '<a href="https://auraplusplus.com/projects/seolinkbuildings" target="_blank" rel="noopener" title="View this project on Aura++">
  <img src="https://auraplusplus.com/images/badges/featured-on-light.svg" alt="Featured on Aura++" width="150" height="44" />
</a>';

    public function test_homepage_html_contains_the_exact_findstack_and_productwatch_snippets(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(self::FINDSTACK_SNIPPET, $html);
        $this->assertStringContainsString(self::PRODUCTWATCH_SNIPPET, $html);
        $this->assertStringContainsString(self::AURA_SNIPPET, $html);
        $this->assertStringContainsString('href="'.self::AURA_HREF.'"', $html);
        $this->assertStringContainsString('class="slb-directory-badges"', $html);
        $this->assertStringContainsString(
            'productId=461bc10a-1844-4e36-9ea7-00d537401124&darkMode=false',
            $html
        );
        $this->assertStringNotContainsString(
            'productId=461bc10a-1844-4e36-9ea7-00d537401124&amp;darkMode=false',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/auraplusplus\.com[^>]*(nofollow|ugc|sponsored)/',
            $html
        );
        $this->assertStringNotContainsString('saasfame', strtolower($html));
    }

    public function test_contact_page_does_not_contain_the_directory_badge_snippets(): void
    {
        $html = $this->get('/contact')->assertOk()->getContent();

        $this->assertStringNotContainsString(self::FINDSTACK_SNIPPET, $html);
        $this->assertStringNotContainsString(self::PRODUCTWATCH_SNIPPET, $html);
        $this->assertStringNotContainsString(self::AURA_SNIPPET, $html);
        $this->assertStringNotContainsString('findstack.com', $html);
        $this->assertStringNotContainsString('productwatch.io', $html);
        $this->assertStringNotContainsString('auraplusplus.com', $html);
        $this->assertStringNotContainsString('slb-directory-badges', $html);
    }

    public function test_csp_allows_the_directory_badge_images(): void
    {
        $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $csp);
        $this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/findstack\.com/', $csp);
        $this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/productwatch\.io/', $csp);
        $this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/auraplusplus\.com/', $csp);
        $this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/francesaas\.fr/', $csp);
    }

    public function test_directory_badges_css_caps_badge_size_without_changing_the_snippets(): void
    {
        $partial = (string) file_get_contents(resource_path('views/partials/directory-badges.blade.php'));

        $this->assertStringContainsString(self::FINDSTACK_SNIPPET, $partial);
        $this->assertStringContainsString(self::PRODUCTWATCH_SNIPPET, $partial);
        $this->assertStringContainsString(self::AURA_SNIPPET, $partial);
        $this->assertStringNotContainsString('SaaSFame', $partial);
        $this->assertMatchesRegularExpression(
            '/\.slb-directory-badges img\s*\{[^}]*height:\s*40px/s',
            $partial
        );
        $this->assertMatchesRegularExpression(
            '/\.slb-directory-badges img\s*\{[^}]*width:\s*auto/s',
            $partial
        );
        $this->assertMatchesRegularExpression(
            '/\.slb-directory-badges img\s*\{[^}]*max-width:\s*180px/s',
            $partial
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\.slb-directory-badges[^\{]*\{[^}]*(display:\s*none|visibility:\s*hidden|opacity:\s*0)/s',
            $partial
        );
    }
}
