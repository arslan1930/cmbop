@if (! app()->environment(['local', 'testing']) && ! app()->runningUnitTests())
@php
    $googleTagId = config('services.google_tag.id', 'GTM-TBJXL8BH');
@endphp
<script async src="https://www.googletagmanager.com/gtm.js?id={{ $googleTagId }}"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
@endif
