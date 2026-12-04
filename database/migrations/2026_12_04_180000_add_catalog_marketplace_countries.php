<?php

use Database\Seeders\CountriesTableSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Codes this migration inserts. Existing marketplace countries are left alone.
     *
     * @var list<string>
     */
    private const NEW_CODES = [
        'tr', 'in', 'my', 'th', 'id', 'ph', 'vn', 'jp', 'kr',
        'eg', 'pk', 'bd', 'ng', 'ke', 'ma',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('countries')) {
            return;
        }

        CountriesTableSeeder::upsertMissing();
        $this->attachLanguagesForNewCountries();
    }

    public function down(): void
    {
        // Keep the rows; marketplace config controls visibility.
    }

    private function attachLanguagesForNewCountries(): void
    {
        if (! Schema::hasTable('languages') || ! Schema::hasTable('country_language')) {
            return;
        }

        $pairs = (array) config('markets.allowed_languages_by_country', []);

        foreach (self::NEW_CODES as $countryCode) {
            $country = DB::table('countries')->where('code', $countryCode)->first();
            if (! $country) {
                continue;
            }

            $languageCodes = array_values((array) ($pairs[$countryCode] ?? ['en']));
            foreach ($languageCodes as $index => $langCode) {
                $language = DB::table('languages')->where('code', strtolower((string) $langCode))->first();
                if (! $language) {
                    continue;
                }

                $exists = DB::table('country_language')
                    ->where('country_id', $country->id)
                    ->where('language_id', $language->id)
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('country_language')->insert([
                    'country_id' => $country->id,
                    'language_id' => $language->id,
                    'is_primary' => $index === 0 ? 1 : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
