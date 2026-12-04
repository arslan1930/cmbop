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

    public function test_footer_css_sizes_the_badge_to_compact_payment_logo_height(): void
    {
        $footer = (string) file_get_contents(resource_path('views/components/footer.blade.php'));

        $this->assertStringContainsString(
            '<a href="https://francesaas.fr/saas/seolinkbuildings?utm_source=site-editeur&amp;utm_medium=referral&amp;utm_campaign=badges-partenaires&amp;utm_content=svg" target="_blank" rel="noopener" title="Profil du SaaS SEOLinkBuildings sur FranceSaaS.fr"><img src="https://francesaas.fr/badge-francesaas.svg" alt="Badge FranceSaaS" width="200" height="44" style="height:auto;"></a>',
            $footer
        );
        $this->assertMatchesRegularExpression(
            '/\.slb-footer-francesaas img\s*\{[^}]*max-height:\s*32px/s',
            $footer
        );
        $this->assertMatchesRegularExpression(
            '/\.slb-footer-francesaas img\s*\{[^}]*width:\s*auto/s',
            $footer
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\.slb-footer-francesaas[^\{]*\{[^}]*(display:\s*none|visibility:\s*hidden|opacity:\s*0)/s',
            $footer
        );
    }
}
