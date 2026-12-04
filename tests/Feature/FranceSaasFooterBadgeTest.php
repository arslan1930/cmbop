<?php

namespace Tests\Feature;

use Tests\TestCase;

class FranceSaasFooterBadgeTest extends TestCase
{
    private const HREF = 'https://francesaas.fr/saas/seolinkbuildings?utm_source=site-editeur&amp;utm_medium=referral&amp;utm_campaign=badges-partenaires&amp;utm_content=svg';

    private const IMG_SRC = 'https://francesaas.fr/badge-francesaas.svg';

    public function test_homepage_html_contains_the_exact_francesaas_badge_href_and_img_src(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(self::HREF, $html);
        $this->assertStringContainsString(self::IMG_SRC, $html);
        $this->assertStringContainsString(
            'href="'.self::HREF.'" target="_blank" rel="noopener" title="Profil du SaaS SEOLinkBuildings sur FranceSaaS.fr"',
            $html
        );
        $this->assertStringNotContainsString(
            'francesaas.fr/saas/seolinkbuildings?utm_source=site-editeur&amp;amp;',
            $html
        );
        $this->assertStringNotContainsString('&utm_campaign=badges-partenaires', $html);
        $this->assertStringNotContainsString('&utm_content=svg', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/francesaas\.fr[^>]*(nofollow|ugc|sponsored)/',
            $html
        );
    }

    public function test_locale_prefixed_public_home_includes_the_francesaas_badge(): void
    {
        $html = $this->get('/fr')->assertOk()->getContent();

        $this->assertStringContainsString(self::HREF, $html);
        $this->assertStringContainsString(self::IMG_SRC, $html);
    }

    public function test_csp_allows_the_francesaas_badge_image(): void
    {
        $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $csp);
        $this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/francesaas\.fr/', $csp);
    }
}
