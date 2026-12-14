<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\VerifiedTraffic;
use Database\Seeders\CategoriesTableSeeder;
use Database\Seeders\CountriesTableSeeder;
use Database\Seeders\LanguagesTableSeeder;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesBlogUploads;
use Tests\TestCase;

class AdminSiteEditVerifiedTrafficFormTest extends TestCase
{
    use CreatesBlogUploads;
    use RefreshDatabase;

    private User $admin;

    private User $publisher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesTableSeeder::class);
        $this->seed(CountriesTableSeeder::class);
        $this->seed(LanguagesTableSeeder::class);
        $this->seed(CategoriesTableSeeder::class);

        $this->admin = $this->userWithRole('admin');
        $this->publisher = $this->userWithRole('publisher');
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_role_id' => $role->id,
        ]);
        $user->roles()->attach($role->id);

        return $user->fresh();
    }

    private function site(array $overrides = []): Site
    {
        return Site::create(array_merge([
            'publisher_id' => $this->publisher->id,
            'site_name' => 'VT Form Site',
            'site_url' => 'https://vt-form-site.example',
            'domain' => 'vt-form-site.example',
            'da' => 40,
            'dr' => 42,
            'traffic' => 15000,
            'country' => 'de',
            'language' => 'de',
            'countries' => ['de'],
            'languages' => ['de'],
            'category' => 'News',
            'price' => 80,
            'publication_time' => 'permanent',
            'link_type' => 'dofollow',
            'description' => str_repeat('Verified traffic form edit page description. ', 3),
            'verified' => true,
            'active' => true,
        ], $overrides));
    }

    private function staffEditFormInnerHtml(string $html): string
    {
        $matched = preg_match(
            '/<form\b[^>]*\bid="staff-site-edit-form"[^>]*>(.*?)<\/form>/is',
            $html,
            $m
        );
        $this->assertSame(1, $matched, 'staff-site-edit-form was not found');

        return $m[1];
    }

    private function assertControlBelongsToEditForm(string $inner, string $html, string $needle): void
    {
        $inForm = str_contains($inner, $needle);
        $pointsAtForm = (bool) preg_match(
            '/'.preg_quote($needle, '/').'[^>]*\bform="staff-site-edit-form"/i',
            $html
        ) || (bool) preg_match(
            '/\bform="staff-site-edit-form"[^>]*'.preg_quote($needle, '/').'/i',
            $html
        );

        $this->assertTrue(
            $inForm || $pointsAtForm,
            $needle.' must sit inside staff-site-edit-form or use form="staff-site-edit-form"'
        );
    }

    public function test_admin_site_edit_has_no_nested_form_when_verified_traffic_schema_is_ready(): void
    {
        $this->assertTrue(VerifiedTraffic::schemaReady());
        $site = $this->site();

        $html = $this->actingAs($this->admin)
            ->get(route('admin.sites.edit', $site->id))
            ->assertOk()
            ->assertSee('id="vt-override-full"', false)
            ->assertSee('form="vt-override-full"', false)
            ->assertSee('id="staff-site-edit-form"', false)
            ->getContent();

        $overridePos = strpos($html, 'id="vt-override-full"');
        $editPos = strpos($html, 'id="staff-site-edit-form"');
        $this->assertNotFalse($overridePos);
        $this->assertNotFalse($editPos);
        $this->assertLessThan($editPos, $overridePos, 'Override form must sit outside the update form');

        $inner = $this->staffEditFormInnerHtml($html);
        $this->assertDoesNotMatchRegularExpression('/<form\b/i', $inner);
        $this->assertControlBelongsToEditForm($inner, $html, 'id="site_image"');
        $this->assertControlBelongsToEditForm($inner, $html, 'Save changes');
        $this->assertStringNotContainsString('id="vt-override-full"', $inner);
    }

    public function test_admin_site_update_saves_a_webp_cover_when_verified_traffic_schema_is_ready(): void
    {
        $this->assertTrue(VerifiedTraffic::schemaReady());
        Storage::fake('public');
        $site = $this->site();

        $this->actingAs($this->admin)
            ->from(route('admin.sites.edit', $site->id))
            ->put(route('admin.sites.update', $site->id), [
                'site_name' => $site->site_name,
                'site_url' => $site->site_url,
                'site_image' => $this->fakeBlogUpload('cover.webp', 40, 40),
            ])
            ->assertRedirect();

        $site->refresh();
        $this->assertNotEmpty($site->site_image);
        $this->assertTrue(Storage::disk('public')->exists((string) $site->site_image));
    }
}
