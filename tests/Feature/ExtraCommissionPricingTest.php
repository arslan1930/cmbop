<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\CartPricingService;
use App\Services\PlatformFeeService;
use Database\Seeders\CategoriesTableSeeder;
use Database\Seeders\CountriesTableSeeder;
use Database\Seeders\LanguagesTableSeeder;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtraCommissionPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesTableSeeder::class);
        $this->seed(CountriesTableSeeder::class);
        $this->seed(LanguagesTableSeeder::class);
        $this->seed(CategoriesTableSeeder::class);
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_role_id' => $role->id,
        ]);
        $user->roles()->attach($role->id);

        return $user->fresh();
    }

    private function siteFor(User $publisher, float $price = 50, array $extra = []): Site
    {
        return Site::create(array_merge([
            'publisher_id' => $publisher->id,
            'site_name' => 'Extra Commission Site',
            'site_url' => 'https://extra-commission.example',
            'domain' => 'extra-commission.example',
            'price' => $price,
            'listing_currency' => 'EUR',
            'listing_price' => $price,
            'active' => true,
            'verified' => true,
            'da' => 40,
            'dr' => 40,
            'traffic' => 8000,
            'country' => 'de',
            'language' => 'de',
            'category' => 'Technology',
            'publication_time' => '7 days',
            'link_type' => 'dofollow',
            'description' => str_repeat('Extra commission listing description. ', 3),
        ], $extra));
    }

    public function test_blank_or_zero_extra_commission_keeps_standard_advertiser_price(): void
    {
        $publisher = $this->userWithRole('publisher');
        $site = $this->siteFor($publisher, 50, ['extra_commission_percent' => null]);
        $pricing = app(CartPricingService::class)->priceForAdvertiser($site);
        $this->assertSame(57.5, $pricing['base']);
        $this->assertSame(50.0, $pricing['publisher_price']);

        $site->forceFill(['extra_commission_percent' => 0])->save();
        $pricing = app(CartPricingService::class)->priceForAdvertiser($site->fresh());
        $this->assertSame(57.5, $pricing['base']);
        $this->assertSame(50.0, $pricing['publisher_price']);
    }

    public function test_advertiser_catalog_shows_final_price_without_markup_copy(): void
    {
        $publisher = $this->userWithRole('publisher');
        $advertiser = $this->userWithRole('advertiser');
        $site = $this->siteFor($publisher, 50, ['extra_commission_percent' => 50]);

        $this->assertSame(82.5, app(PlatformFeeService::class)->advertiserPrice(50, 50));

        $html = $this->actingAs($advertiser)
            ->get(route('advertiser.catalog'))
            ->assertOk()
            ->assertDontSee('platform fee', false)
            ->assertDontSee('extra commission', false)
            ->getContent();

        $this->assertStringContainsString('base-price-display">€82.50', $html);
        $this->assertStringContainsString('data-base-price="82.5"', $html);
        $this->assertStringNotContainsString('base-price-display">€50.00', $html);
        $this->assertStringNotContainsString('base-price-display">€57.50', $html);
    }

    public function test_publisher_still_sees_listed_price_and_hidden_column_stays_out_of_json(): void
    {
        $publisher = $this->userWithRole('publisher');
        $site = $this->siteFor($publisher, 50, ['extra_commission_percent' => 50]);

        $this->actingAs($publisher)
            ->get(route('publisher.websites'))
            ->assertOk()
            ->assertDontSee('extra commission', false);

        $html = $this->actingAs($publisher)
            ->get(route('publisher.sites.ajax'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('€50.00', $html);
        $this->assertStringNotContainsString('€82.50', $html);
        $this->assertStringNotContainsString('€57.50', $html);
        $this->assertArrayNotHasKey('extra_commission_percent', $site->toArray());
        $this->assertSame(50.0, (float) $site->fresh()->extra_commission_percent);
    }

    public function test_publisher_price_edit_does_not_wipe_extra_commission(): void
    {
        $publisher = $this->userWithRole('publisher');
        $site = $this->siteFor($publisher, 50, [
            'extra_commission_percent' => 50,
            'example_url' => 'https://extra-commission.example/sample',
            'turnaround_time' => '3days',
            'categories' => ['Technology'],
        ]);

        $this->actingAs($publisher)->put(route('publisher.sites.update', $site->id), [
            'exampleUrl' => $site->example_url,
            'da' => $site->da,
            'dr' => $site->dr,
            'traffic' => $site->traffic,
            'country' => $site->country,
            'language' => $site->language,
            'categories' => ['Technology'],
            'price' => 60,
            'turnaround_time' => '3days',
            'publicationTime' => 'permanent',
            'link_type' => $site->link_type,
            'siteDescription' => $site->description,
            'site_tag' => 'as_you_prefer',
            'extra_commission_percent' => 0,
        ])->assertRedirect();

        $fresh = $site->fresh();
        $this->assertSame(60.0, (float) $fresh->price);
        $this->assertSame(50.0, (float) $fresh->extra_commission_percent);
    }

    public function test_admin_can_set_and_clear_extra_commission_on_site_edit(): void
    {
        $admin = $this->userWithRole('admin');
        $publisher = $this->userWithRole('publisher');
        $site = $this->siteFor($publisher, 50);

        $this->actingAs($admin)
            ->get(route('admin.sites.edit', $site->id))
            ->assertOk()
            ->assertSee('Extra commission', false)
            ->assertSee('Advertiser price', false);

        $this->actingAs($admin)
            ->putJson(route('admin.sites.update', $site->id), [
                'site_name' => $site->site_name,
                'site_url' => $site->site_url,
                'da' => $site->da,
                'dr' => $site->dr,
                'traffic' => $site->traffic,
                'country' => $site->country,
                'language' => $site->language,
                'price' => 50,
                'extra_commission_percent' => 50,
                'publication_time' => 'permanent',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(50.0, (float) $site->fresh()->extra_commission_percent);
        $this->assertNotNull(ActivityLog::query()->where('action', 'site.updated')->first());

        $this->actingAs($admin)
            ->putJson(route('admin.sites.update', $site->id), [
                'site_name' => $site->site_name,
                'site_url' => $site->site_url,
                'da' => $site->da,
                'dr' => $site->dr,
                'traffic' => $site->traffic,
                'country' => $site->country,
                'language' => $site->language,
                'price' => 50,
                'extra_commission_percent' => '',
                'publication_time' => 'permanent',
            ])
            ->assertOk();

        $this->assertNull($site->fresh()->extra_commission_percent);
    }

    public function test_checkout_snapshot_keeps_publisher_payout_at_listed_price(): void
    {
        $publisher = $this->userWithRole('publisher');
        $site = $this->siteFor($publisher, 50, ['extra_commission_percent' => 50]);
        $pricing = app(CartPricingService::class)->priceForAdvertiser($site);

        $this->assertSame(82.5, $pricing['total']);
        $this->assertSame(50.0, $pricing['publisher_price']);
        $this->assertSame(32.5, $pricing['platform_fee_amount']);
    }
}
