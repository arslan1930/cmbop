@php
    $googleTagId = config('services.google_tag.id', 'GTM-TBJXL8BH');
    $host = strtolower((string) request()->getHost());
    $devHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
        || str_ends_with($host, '.test')
        || str_ends_with($host, '.local');
    $enabled = (bool) config('services.google_tag.enabled', true);
    $forceInTests = config('services.google_tag.force') === true;
    $renderGoogleTag = $enabled
        && ! $devHost
        && (! app()->runningUnitTests() || $forceInTests);
@endphp
@if ($renderGoogleTag)
<script async src="https://www.googletagmanager.com/gtm.js?id={{ $googleTagId }}"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
@endif
