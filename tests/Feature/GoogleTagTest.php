<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleTagTest extends TestCase
{
    use RefreshDatabase;

    private function assertGoogleTagOnceRightAfterHead(string $html): void
    {
        $this->assertSame(1, substr_count($html, 'GTM-TBJXL8BH'));
        $this->assertSame(1, substr_count($html, 'https://www.googletagmanager.com/gtm.js?id=GTM-TBJXL8BH'));
        $this->assertMatchesRegularExpression(
            '/<head>\s*<script async src="https:\/\/www\.googletagmanager\.com\/gtm\.js\?id=GTM-TBJXL8BH"><\/script>/',
            $html
        );
    }

    private function useNonTestingEnv(): void
    {
        $this->app['env'] = 'staging';
        config(['app.env' => 'staging']);
    }

    public function test_homepage_includes_google_tag_once_right_after_head(): void
    {
        $this->useNonTestingEnv();

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertGoogleTagOnceRightAfterHead($html);
    }

    public function test_pricing_page_includes_google_tag_once_right_after_head(): void
    {
        $this->useNonTestingEnv();

        $html = $this->get('/pricing')->assertOk()->getContent();

        $this->assertGoogleTagOnceRightAfterHead($html);
    }

    public function test_admin_page_does_not_include_google_tag(): void
    {
        $this->seed(RolesTableSeeder::class);

        $role = Role::where('name', 'admin')->firstOrFail();
        $admin = User::factory()->create([
            'active_role_id' => $role->id,
            'email_verified_at' => now(),
        ]);
        $admin->roles()->attach($role->id);

        $this->useNonTestingEnv();

        $html = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('GTM-TBJXL8BH', $html);
        $this->assertStringNotContainsString('googletagmanager.com/gtm.js', $html);
    }

    public function test_csp_allows_google_tag_manager(): void
    {
        $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('https://www.googletagmanager.com', $csp);
        $this->assertStringContainsString('https://*.googletagmanager.com', $csp);
        $this->assertStringContainsString('https://www.google-analytics.com', $csp);
        $this->assertStringContainsString('https://*.google-analytics.com', $csp);
        $this->assertStringContainsString('https://*.analytics.google.com', $csp);
        $this->assertMatchesRegularExpression('/script-src[^;]*https:\/\/www\.googletagmanager\.com/', $csp);
        $this->assertMatchesRegularExpression('/connect-src[^;]*https:\/\/www\.googletagmanager\.com/', $csp);
        $this->assertMatchesRegularExpression('/frame-src[^;]*https:\/\/www\.googletagmanager\.com/', $csp);
    }

    public function test_testing_env_does_not_include_google_tag(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertTrue(app()->runningUnitTests());

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('GTM-TBJXL8BH', $html);
        $this->assertStringNotContainsString('googletagmanager.com/gtm.js', $html);
    }
}
