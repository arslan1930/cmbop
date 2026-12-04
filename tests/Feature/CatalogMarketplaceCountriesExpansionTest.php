<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Country;
use App\Models\Language;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\Catalog\CatalogCountryBuckets;
use App\Support\MarketplacePicker;
use Database\Seeders\CategoriesTableSeeder;
use Database\Seeders\CountriesTableSeeder;
use Database\Seeders\CountryLanguageSeeder;
use Database\Seeders\LanguagesTableSeeder;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CatalogMarketplaceCountriesExpansionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Countries requested for the catalog picker. ISO code => expected English name.
     *
     * @var array<string, string>
     */
    private const REQUESTED = [
        'ca' => 'Canada',
        'au' => 'Australia',
        'sg' => 'Singapore',
        'ae' => 'United Arab Emirates',
        'be' => 'Belgium',
        'fi' => 'Finland',
        'cz' => 'Czech Republic',
        'br' => 'Brazil',
        'mx' => 'Mexico',
        'sa' => 'Saudi Arabia',
        'qa' => 'Qatar',
        'tr' => 'Turkey',
        'in' => 'India',
        'my' => 'Malaysia',
        'ie' => 'Ireland',
        'nz' => 'New Zealand',
        'th' => 'Thailand',
        'id' => 'Indonesia',
        'ph' => 'Philippines',
        'vn' => 'Vietnam',
        'jp' => 'Japan',
        'kr' => 'South Korea',
        'hk' => 'Hong Kong',
        'tw' => 'Taiwan',
        'sk' => 'Slovakia',
        'hr' => 'Croatia',
        'si' => 'Slovenia',
        'lt' => 'Lithuania',
        'lv' => 'Latvia',
        'lu' => 'Luxembourg',
        'cy' => 'Cyprus',
        'mt' => 'Malta',
        'kw' => 'Kuwait',
        'bh' => 'Bahrain',
        'om' => 'Oman',
        'eg' => 'Egypt',
        'pk' => 'Pakistan',
        'bd' => 'Bangladesh',
        'ar' => 'Argentina',
        'co' => 'Colombia',
        'cl' => 'Chile',
        'pe' => 'Peru',
        'za' => 'South Africa',
        'ng' => 'Nigeria',
        'ke' => 'Kenya',
        'ma' => 'Morocco',
        'ua' => 'Ukraine',
        'rs' => 'Serbia',
        'is' => 'Iceland',
    ];

    /**
     * Codes that were not in the marketplace allowlist before this change.
     *
     * @var list<string>
     */
    private const ADDED = [
        'tr', 'in', 'my', 'th', 'id', 'ph', 'vn', 'jp', 'kr',
        'eg', 'pk', 'bd', 'ng', 'ke', 'ma',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesTableSeeder::class);
        $this->seed(CountriesTableSeeder::class);
        $this->seed(LanguagesTableSeeder::class);
        $this->seed(CountryLanguageSeeder::class);
        $this->seed(CategoriesTableSeeder::class);
        Cache::flush();
    }

    public function test_requested_catalog_countries_are_in_allowlist_helper_and_db(): void
    {
        $allowed = array_map('strtolower', (array) config('markets.allowed_country_codes', []));
        $helper = marketplace_countries();
        $this->assertArrayNotHasKey('il', $helper);
        $this->assertNotContains('il', $allowed);

        foreach (self::REQUESTED as $code => $name) {
            $this->assertContains($code, $allowed, $code.' missing from markets.allowed_country_codes');
            $this->assertSame($name, $helper[$code] ?? null, $code.' helper label');

            $row = Country::marketplace()->where('code', $code)->first();
            $this->assertNotNull($row, $code.' missing from countries table');
            $this->assertSame($name, $row->name);
        }
    }

    public function test_new_countries_have_existing_marketplace_language_pairs(): void
    {
        $pairs = (array) config('markets.allowed_languages_by_country', []);
        $english = Language::marketplace()->where('code', 'en')->first();
        $this->assertNotNull($english);

        foreach (self::ADDED as $code) {
            $this->assertArrayHasKey($code, $pairs);
            $country = Country::marketplace()->where('code', $code)->firstOrFail();
            $this->assertNotEmpty($country->languages, $code.' has no language rows');

            $langCodes = $country->languages->pluck('code')->map(fn ($c) => strtolower((string) $c))->all();
            foreach ($pairs[$code] as $expected) {
                $this->assertContains($expected, $langCodes, $code.' missing language '.$expected);
            }
        }

        $egypt = Country::marketplace()->where('code', 'eg')->firstOrFail();
        $this->assertSame('ar', $egypt->languages()->wherePivot('is_primary', true)->first()?->code);

        $morocco = Country::marketplace()->where('code', 'ma')->firstOrFail();
        $this->assertSame('ar', $morocco->languages()->wherePivot('is_primary', true)->first()?->code);
        $this->assertTrue($morocco->languages()->where('languages.code', 'fr')->exists());
    }

    public function test_advertiser_catalog_and_publisher_picker_list_new_countries(): void
    {
        $advertiserRole = Role::where('name', 'advertiser')->firstOrFail();
        $advertiser = User::factory()->create([
            'email_verified_at' => now(),
            'active_role_id' => $advertiserRole->id,
        ]);
        $advertiser->roles()->attach($advertiserRole->id);

        $html = $this->actingAs($advertiser)
            ->get(route('advertiser.catalog'))
            ->assertOk()
            ->getContent();

        foreach (self::ADDED as $code) {
            $this->assertStringContainsString('value="'.$code.'"', $html, 'catalog filter '.$code);
            $this->assertStringContainsString('data-name="'.self::REQUESTED[$code].'"', $html, 'catalog label '.$code);
        }
        $this->assertStringContainsString('Type to search countries', $html);
        $this->assertStringNotContainsString('value="il"', $html);
        $this->assertStringNotContainsString('data-name="Israel"', $html);

        $publisherRole = Role::where('name', 'publisher')->firstOrFail();
        $publisher = User::factory()->create([
            'email_verified_at' => now(),
            'active_role_id' => $publisherRole->id,
        ]);
        $publisher->roles()->attach($publisherRole->id);

        $publisherHtml = $this->actingAs($publisher)
            ->get(route('publisher.websites'))
            ->assertOk()
            ->getContent();

        foreach (self::ADDED as $code) {
            $this->assertStringContainsString('data-value="'.$code.'"', $publisherHtml, 'publisher picker '.$code);
            $this->assertStringContainsString('data-label="'.self::REQUESTED[$code].'"', $publisherHtml, 'publisher label '.$code);
        }
        $this->assertStringContainsString('Search countries', $publisherHtml);

        $pickerCodes = MarketplacePicker::countries()->pluck('code')->all();
        foreach (self::ADDED as $code) {
            $this->assertContains($code, $pickerCodes);
        }
        $this->assertNotContains('il', $pickerCodes);
    }

    public function test_publisher_can_save_sites_for_new_english_and_arabic_markets(): void
    {
        Queue::fake();

        $role = Role::where('name', 'publisher')->firstOrFail();
        $publisher = User::factory()->create([
            'email_verified_at' => now(),
            'active_role_id' => $role->id,
        ]);
        $publisher->roles()->attach($role->id);
        $category = Category::query()->orderBy('name')->value('name');
        $this->assertNotEmpty($category);

        foreach ([
            'in' => 'en',
            'tr' => 'en',
            'jp' => 'en',
            'eg' => 'ar',
            'ma' => 'fr',
        ] as $country => $language) {
            $domain = $country.'-catalog-expand.example';
            $response = $this->actingAs($publisher)->post(route('publisher.sites.store'), [
                'siteName' => 'Catalog '.$country,
                'siteUrl' => $domain,
                'exampleUrl' => 'https://'.$domain.'/sample-post',
                'da' => 30,
                'dr' => 35,
                'traffic' => 4000,
                'country' => $country,
                'language' => $language,
                'categories' => $category,
                'price' => 90,
                'turnaround_time' => '3days',
                'publicationTime' => 'permanent',
                'link_type' => 'dofollow',
                'siteDescription' => str_repeat('Editorial guest post site for marketplace country expansion. ', 3),
                'site_tag' => 'as_you_prefer',
            ]);

            $response->assertRedirect();
            $response->assertSessionHas('success');
            $response->assertSessionHasNoErrors();

            $site = Site::where('domain', $domain)->first();
            $this->assertNotNull($site, $country);
            $this->assertSame($country, $site->country);
            $this->assertSame([$country], $site->countries);
            $this->assertSame($language, $site->language);
        }
    }

    public function test_new_codes_are_in_ordered_buckets_and_not_israel(): void
    {
        $buckets = new CatalogCountryBuckets;
        $ordered = $buckets->orderedCodes();

        foreach (self::ADDED as $code) {
            $this->assertContains($code, $ordered, $code.' missing from catalog order');
        }
        $this->assertNotContains('il', $ordered);
        $this->assertSame('small_europe', $buckets->bucketFor('tr'));
        $this->assertSame('other_english', $buckets->bucketFor('in'));
        $this->assertSame('other_language_markets', $buckets->bucketFor('jp'));
        $this->assertSame('other_language_markets', $buckets->bucketFor('eg'));
    }

    public function test_upsert_missing_is_idempotent_and_does_not_rename_existing(): void
    {
        $germany = Country::query()->where('code', 'de')->firstOrFail();
        $originalName = $germany->name;
        $originalId = $germany->id;
        $indiaId = Country::query()->where('code', 'in')->value('id');

        CountriesTableSeeder::upsertMissing();
        CountriesTableSeeder::upsertMissing();

        $this->assertSame($originalName, Country::query()->where('code', 'de')->value('name'));
        $this->assertSame($originalId, Country::query()->where('code', 'de')->value('id'));
        $this->assertSame($indiaId, Country::query()->where('code', 'in')->value('id'));
        $this->assertSame(1, Country::query()->where('code', 'in')->count());
        $this->assertSame(0, Country::query()->where('code', 'il')->count());
    }
}
