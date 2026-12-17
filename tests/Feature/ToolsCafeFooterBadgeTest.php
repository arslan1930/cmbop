<?php

namespace Tests\Feature;

use Tests\TestCase;

class ToolsCafeFooterBadgeTest extends TestCase
{
    private const HREF = 'https://tools.cafe';

    private const IMG_SRC = 'https://tools.cafe/b/light.svg';

    public function test_homepage_html_contains_the_badge_href_and_img_src(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(self::HREF, $html);
        $this->assertStringContainsString(self::IMG_SRC, $html);
        $this->assertStringContainsString(
            '<a href="'.self::HREF.'" target="_blank" rel="noopener">',
            $html
        );
        $this->assertStringContainsString(
            '<img src="'.self::IMG_SRC.'" alt="Featured on tools.cafe" width="256" height="80" />',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/tools\.cafe[^>]*(nofollow|ugc|sponsored)/',
            $html
        );
    }

    public function test_locale_prefixed_public_home_includes_the_badge(): void
    {
        $html = $this->get('/fr')->assertOk()->getContent();

        $this->assertStringContainsString(self::HREF, $html);
        $this->assertStringContainsString(self::IMG_SRC, $html);
    }

    public function test_csp_allows_the_badge_image(): void
    {
        $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $csp);
        $this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/tools\.cafe/', $csp);
    }

    public function test_footer_css_sizes_the_badge_to_compact_payment_logo_height(): void
    {
        $footer = (string) file_get_contents(resource_path('views/components/footer.blade.php'));

        $this->assertStringContainsString(
            '<a href="https://tools.cafe" target="_blank" rel="noopener">
  <img src="https://tools.cafe/b/light.svg" alt="Featured on tools.cafe" width="256" height="80" />
</a>',
            $footer
        );
        $this->assertMatchesRegularExpression(
            '/\.slb-footer-toolscafe img\s*\{[^}]*max-height:\s*32px/s',
            $footer
        );
        $this->assertMatchesRegularExpression(
            '/\.slb-footer-toolscafe img\s*\{[^}]*width:\s*auto/s',
            $footer
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\.slb-footer-toolscafe[^\{]*\{[^}]*(display:\s*none|visibility:\s*hidden|opacity:\s*0)/s',
            $footer
        );
    }
}
