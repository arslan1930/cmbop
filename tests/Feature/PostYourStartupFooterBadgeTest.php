<?php

namespace Tests\Feature;

use Tests\TestCase;

class PostYourStartupFooterBadgeTest extends TestCase
{
    private const HREF = 'https://postyourstartup.com/startup/seolinkbuildings?ref=badge';

    private const IMG_SRC = 'https://postyourstartup.com/api/badge/seolinkbuildings?theme=light';

    public function test_homepage_html_contains_the_badge_href_and_img_src(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(self::HREF, $html);
        $this->assertStringContainsString(self::IMG_SRC, $html);
        $this->assertStringContainsString(
            '<a href="'.self::HREF.'" target="_blank">',
            $html
        );
        $this->assertStringContainsString(
            '<img src="'.self::IMG_SRC.'" alt="Featured on PostYourStartup" width="212" height="55" />',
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
        $this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/postyourstartup\.com/', $csp);
    }
}
