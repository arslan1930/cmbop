<?php

/**
 * Marketplace targeting: Europe + English-speaking regions + Latin America +
 * East / Southeast / South Asia + Africa + Gulf (Arabic). Israel is not listed.
 */
$allowedLanguageCodes = [
    // EU official languages (+ English)
    'bg', // Bulgarian
    'hr', // Croatian
    'cs', // Czech
    'da', // Danish
    'nl', // Dutch
    'en', // English
    'et', // Estonian
    'fi', // Finnish
    'fr', // French
    'de', // German
    'el', // Greek
    'hu', // Hungarian
    'ga', // Irish
    'it', // Italian
    'lv', // Latvian
    'lt', // Lithuanian
    'mt', // Maltese
    'pl', // Polish
    'pt', // Portuguese (EU + Latin America)
    'ro', // Romanian
    'sk', // Slovak
    'sl', // Slovenian
    'es', // Spanish (EU + Latin America)
    'sv', // Swedish

    // EU / European regional languages
    'ca', // Catalan
    'gl', // Galician
    'eu', // Basque
    'cy', // Welsh
    'gd', // Scottish Gaelic
    'lb', // Luxembourgish
    'rm', // Romansh
    'no', // Norwegian (EEA / Europe)

    // Chinese
    'zh',

    // Arabic (Gulf region)
    'ar',
];

$europeCountryCodes = [
    'al', 'at', 'ba', 'be', 'bg', 'ch', 'cy', 'cz', 'de', 'dk', 'ee', 'es', 'fi', 'fr',
    'gr', 'hr', 'hu', 'ie', 'is', 'it', 'li', 'lt', 'lu', 'lv', 'md', 'me', 'mk', 'mt', 'nl',
    'no', 'pl', 'pt', 'ro', 'rs', 'se', 'si', 'sk', 'tr', 'ua', 'uk',
];

$englishRegionCountryCodes = [
    'us', // United States
    'ca', // Canada
    'uk', // United Kingdom (also Europe)
    'ie', // Ireland (also Europe)
    'au', // Australia
    'nz', // New Zealand
    'za', // South Africa
    'sg', // Singapore (English + Chinese)
    'in', // India
    'my', // Malaysia
    'ph', // Philippines
    'pk', // Pakistan
    'bd', // Bangladesh
    'ng', // Nigeria
    'ke', // Kenya
];

$latinAmericaCountryCodes = [
    'ar', // Argentina
    'bo', // Bolivia
    'br', // Brazil
    'cl', // Chile
    'co', // Colombia
    'cr', // Costa Rica
    'cu', // Cuba
    'do', // Dominican Republic
    'ec', // Ecuador
    'sv', // El Salvador
    'gt', // Guatemala
    'hn', // Honduras
    'mx', // Mexico
    'ni', // Nicaragua
    'pa', // Panama
    'py', // Paraguay
    'pe', // Peru
    'pr', // Puerto Rico
    'uy', // Uruguay
    've', // Venezuela
];

$chineseCountryCodes = [
    'cn', // China
    'tw', // Taiwan
    'hk', // Hong Kong
    'mo', // Macau
    'sg', // Singapore
];

$eastAsiaExtraCountryCodes = [
    'jp', // Japan
    'kr', // South Korea
];

$southeastAsiaCountryCodes = [
    'my', // Malaysia (also English region)
    'th', // Thailand
    'id', // Indonesia
    'ph', // Philippines (also English region)
    'vn', // Vietnam
];

$southAsiaCountryCodes = [
    'in', // India (also English region)
    'pk', // Pakistan
    'bd', // Bangladesh
];

$africaCountryCodes = [
    'za', // South Africa (also English region)
    'ng', // Nigeria
    'ke', // Kenya
    'ma', // Morocco
];

$gulfCountryCodes = [
    'ae', // United Arab Emirates
    'sa', // Saudi Arabia
    'qa', // Qatar
    'kw', // Kuwait
    'bh', // Bahrain
    'om', // Oman
    'eg', // Egypt
];

$allowedCountryCodes = array_values(array_unique(array_merge(
    $europeCountryCodes,
    $englishRegionCountryCodes,
    $latinAmericaCountryCodes,
    $chineseCountryCodes,
    $eastAsiaExtraCountryCodes,
    $southeastAsiaCountryCodes,
    $southAsiaCountryCodes,
    $africaCountryCodes,
    $gulfCountryCodes
)));

// Advertiser catalog country picker: fixed select helpers (buyer multi-select only).
$catalogCountryGroups = [
    'dach_plus' => ['de', 'at', 'ch', 'lu', 'li'],
    'nordics' => ['se', 'no', 'dk', 'fi', 'is'],
];

// Display order buckets (first match wins; a code never appears twice).
$bigEuropeOrder = ['de', 'fr', 'it', 'es', 'uk', 'nl', 'pl'];
$nordicsOrder = ['se', 'no', 'dk', 'fi', 'is'];
$smallEuropeOrder = array_values(array_diff($europeCountryCodes, $bigEuropeOrder, $nordicsOrder));
sort($smallEuropeOrder);
$bigEnglishOrder = ['us', 'ca', 'au'];
$otherEnglishOrder = ['nz', 'za', 'sg', 'in', 'my', 'ph', 'pk', 'bd', 'ng', 'ke'];
$otherLanguageOrder = array_values(array_unique(array_merge(
    $latinAmericaCountryCodes,
    $chineseCountryCodes,
    $eastAsiaExtraCountryCodes,
    $gulfCountryCodes,
    ['th', 'id', 'vn', 'ma']
)));
sort($otherLanguageOrder);

$assignedOrderCodes = array_values(array_unique(array_merge(
    $bigEuropeOrder,
    $nordicsOrder,
    $smallEuropeOrder,
    $bigEnglishOrder,
    $otherEnglishOrder,
    $otherLanguageOrder
)));
$allOtherOrder = array_values(array_diff($allowedCountryCodes, $assignedOrderCodes));
sort($allOtherOrder);

/*
| Country → allowed languages (publisher + filters).
| Germany → German only; Gulf Arabic markets → Arabic + English.
| Keep in sync with database/seeders/CountryLanguageSeeder.php.
*/
$allowedLanguagesByCountry = [
    // Europe
    'al' => ['en'],
    'at' => ['de'],
    'ba' => ['hr', 'en'],
    'be' => ['nl', 'fr', 'de'],
    'bg' => ['bg'],
    'ch' => ['de', 'fr', 'it', 'rm'],
    'cy' => ['el', 'en'],
    'cz' => ['cs'],
    'de' => ['de'],
    'dk' => ['da'],
    'ee' => ['et'],
    'es' => ['es', 'ca', 'gl', 'eu'],
    'fi' => ['fi', 'sv'],
    'fr' => ['fr'],
    'gr' => ['el'],
    'hr' => ['hr'],
    'hu' => ['hu'],
    'ie' => ['en', 'ga'],
    'is' => ['en'],
    'it' => ['it'],
    'li' => ['de'],
    'lt' => ['lt'],
    'lu' => ['lb', 'fr', 'de'],
    'lv' => ['lv'],
    'md' => ['ro', 'en'],
    'me' => ['en'],
    'mk' => ['en'],
    'mt' => ['mt', 'en'],
    'nl' => ['nl'],
    'no' => ['no'],
    'pl' => ['pl'],
    'pt' => ['pt'],
    'ro' => ['ro'],
    'rs' => ['en'],
    'se' => ['sv'],
    'si' => ['sl'],
    'sk' => ['sk'],
    'tr' => ['en'],
    'ua' => ['en'],
    'uk' => ['en', 'cy', 'gd'],

    // English-speaking regions
    'us' => ['en', 'es'],
    'ca' => ['en', 'fr'],
    'au' => ['en'],
    'nz' => ['en'],
    'za' => ['en'],
    'sg' => ['en', 'zh'],
    'in' => ['en'],
    'my' => ['en'],
    'ph' => ['en'],
    'pk' => ['en'],
    'bd' => ['en'],
    'ng' => ['en'],
    'ke' => ['en'],

    // Latin America
    'ar' => ['es'],
    'bo' => ['es'],
    'br' => ['pt'],
    'cl' => ['es'],
    'co' => ['es'],
    'cr' => ['es'],
    'cu' => ['es'],
    'do' => ['es'],
    'ec' => ['es'],
    'sv' => ['es'],
    'gt' => ['es'],
    'hn' => ['es'],
    'mx' => ['es'],
    'ni' => ['es'],
    'pa' => ['es'],
    'py' => ['es'],
    'pe' => ['es'],
    'pr' => ['es', 'en'],
    'uy' => ['es'],
    've' => ['es'],

    // Chinese markets
    'cn' => ['zh', 'en'],
    'tw' => ['zh', 'en'],
    'hk' => ['zh', 'en'],
    'mo' => ['zh', 'pt', 'en'],

    // Gulf (Arabic + English)
    'ae' => ['ar', 'en'],
    'sa' => ['ar', 'en'],
    'qa' => ['ar', 'en'],
    'kw' => ['ar', 'en'],
    'bh' => ['ar', 'en'],
    'om' => ['ar', 'en'],
    'eg' => ['ar', 'en'],

    // East / Southeast Asia (existing marketplace languages only)
    'jp' => ['en'],
    'kr' => ['en'],
    'th' => ['en'],
    'id' => ['en'],
    'vn' => ['en'],

    // Africa
    'ma' => ['ar', 'fr'],
];

return [

    'allowed_language_codes' => $allowedLanguageCodes,

    // Alias used by older migrations / scopes
    'european_language_codes' => $allowedLanguageCodes,

    'allowed_country_codes' => $allowedCountryCodes,

    'allowed_country_regions' => [
        'Europe',
        'North America',
        'Latin America',
        'East Asia',
        'Southeast Asia',
        'South Asia',
        'Oceania',
        'Africa',
        'Middle East',
    ],

    'europe_country_codes' => $europeCountryCodes,
    'english_region_country_codes' => $englishRegionCountryCodes,
    'latin_america_country_codes' => $latinAmericaCountryCodes,
    'chinese_country_codes' => $chineseCountryCodes,
    'east_asia_extra_country_codes' => $eastAsiaExtraCountryCodes,
    'southeast_asia_country_codes' => $southeastAsiaCountryCodes,
    'south_asia_country_codes' => $southAsiaCountryCodes,
    'africa_country_codes' => $africaCountryCodes,
    'gulf_country_codes' => $gulfCountryCodes,

    /*
    |--------------------------------------------------------------------------
    | Country → allowed languages (country-first pairing)
    |--------------------------------------------------------------------------
    |
    | Publishers must pick country first, then a language from this list.
    | Catalog/library/wizard use the same pairs when country is set.
    | Language-only catalog browse (Option A) is unchanged.
    |
    */
    'allowed_languages_by_country' => $allowedLanguagesByCountry,

    /*
    |--------------------------------------------------------------------------
    | Catalog country picker groups (buyer shortcuts)
    |--------------------------------------------------------------------------
    |
    | Each site still belongs to exactly one country. These groups only help
    | advertisers multi-select related markets (OR filter).
    |
    */
    'catalog_country_groups' => $catalogCountryGroups,

    /*
    |--------------------------------------------------------------------------
    | Catalog country display order
    |--------------------------------------------------------------------------
    |
    | Popular + Recent pin above this in the UI. Within this list, codes follow
    | bucket priority 1→7. First bucket wins (uk is Big Europe only, not English).
    |
    */
    'catalog_country_order' => [
        'big_europe' => $bigEuropeOrder,
        'nordics' => $nordicsOrder,
        'small_europe' => $smallEuropeOrder,
        'big_english' => $bigEnglishOrder,
        'other_english' => $otherEnglishOrder,
        'other_language_markets' => $otherLanguageOrder,
        'all_other' => $allOtherOrder,
    ],

];
