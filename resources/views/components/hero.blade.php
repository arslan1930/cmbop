@php
    $marketplaceHref = localized_url('marketplace');
    $publisherHref = localized_url('become-a-publisher');
@endphp

<section class="slb-hero">
  <div class="slb-hero-bg" aria-hidden="true"></div>
  <div class="slb-hero-grid" aria-hidden="true"></div>

  <div class="container-fluid slb-hero-inner">
    <div class="slb-hero-copy">
      <div class="slb-hero-brand-stack">
        <picture>
          <source type="image/webp" srcset="{{ asset('assets/img/logo1-hero.webp') }}?v={{ @filemtime(public_path('assets/img/logo1-hero.webp')) ?: '1' }}">
          <img src="{{ asset('assets/img/logo1.png') }}?v={{ @filemtime(public_path('assets/img/logo1.png')) ?: '1' }}"
               alt="SEOLinkBuildings"
               class="slb-hero-mark"
               width="1006"
               height="280"
               fetchpriority="high"
               decoding="sync">
        </picture>
      </div>

      <h1 class="slb-hero-title">{{ __('messages.hero_support') }}</h1>

      @php
          $englishHomeIntro = class_exists(\App\Support\HomepageAiVisibility::class)
              && method_exists(\App\Support\HomepageAiVisibility::class, 'isEnglishHome')
              && \App\Support\HomepageAiVisibility::isEnglishHome()
              && view()->exists('components.homepage-intro');
      @endphp
      @unless($englishHomeIntro)
      <p class="slb-hero-tagline">{{ __('messages.hero_tagline') }}</p>
      @endunless

      @if($englishHomeIntro)
        @include('components.homepage-intro')
      @endif

      <form class="slb-hero-search" action="{{ $marketplaceHref }}" method="get" role="search">
        <label class="visually-hidden" for="heroMarketplaceSearch">{{ __('messages.hero_search_label') }}</label>
        <input type="search"
               id="heroMarketplaceSearch"
               name="search"
               class="slb-hero-search__input"
               placeholder="{{ __('messages.hero_search_placeholder') }}"
               autocomplete="off"
               enterkeyhint="search">
        <button type="submit" class="slb-hero-search__submit">{{ __('messages.hero_search_submit') }}</button>
      </form>

      <div class="slb-hero-cta-group">
        <a href="{{ url('/register') }}" class="slb-hero-cta">
          {{ __('messages.get_started') }}
        </a>
        <a href="{{ $publisherHref }}" class="slb-hero-cta-secondary">
          {{ __('messages.nav_become_publisher') }}
        </a>
      </div>

      <a href="{{ $marketplaceHref }}" class="slb-hero-catalog-text">
        {{ __('messages.nav_marketplace') }}
        <i class="fa fa-arrow-right" aria-hidden="true"></i>
      </a>
    </div>

    @if (view()->exists('components.hero-catalog-preview'))
      @include('components.hero-catalog-preview')
    @endif
  </div>
</section>

@push('page_styles')
<link href="{{ asset('assets/css/hero.css') }}?v={{ @filemtime(public_path('assets/css/hero.css')) ?: '1' }}" rel="stylesheet">
<style>
  /* Homepage only: lock nav size in <head> so the 1006×280 wordmark
     cannot paint full-size and then shrink (scale-up flash on land/refresh).
     Match navbar.blade.php breakpoints; kill size transitions. */
  :root { --public-navbar-height: 88px; }
  body { padding-top: var(--public-navbar-height); }
  #mainNavbar,
  #mainNavbar .navbar-logo,
  #mainNavbar .navbar-brand {
    transition: none !important;
  }
  #mainNavbar { padding: 0.75rem 0; }
  #mainNavbar .navbar-logo {
    height: 52px;
    max-height: 52px;
    width: auto;
    max-width: min(240px, 52vw);
    object-fit: contain;
  }
  #mainNavbar .navbar-brand {
    max-width: min(240px, 52vw);
  }
  @media (min-width: 992px) and (max-width: 1399.98px) {
    :root { --public-navbar-height: 76px; }
    #mainNavbar { padding: 0.45rem 0; }
    #mainNavbar .navbar-logo {
      height: 44px;
      max-height: 44px;
      max-width: min(180px, 22vw);
    }
    #mainNavbar .navbar-brand { max-width: min(180px, 22vw); }
  }
  @media (min-width: 1400px) {
    :root { --public-navbar-height: 96px; }
    #mainNavbar .navbar-logo {
      height: 64px;
      max-height: 64px;
      max-width: min(300px, 30vw);
    }
    #mainNavbar .navbar-brand { max-width: min(300px, 30vw); }
  }
  @media (max-width: 991.98px) {
    :root { --public-navbar-height: 76px; }
  }
  @media (max-width: 575.98px) {
    :root { --public-navbar-height: 72px; }
    #mainNavbar .navbar-logo {
      height: 44px;
      max-height: 44px;
      max-width: min(200px, 56vw);
    }
    #mainNavbar .navbar-brand { max-width: min(200px, 56vw); }
  }
</style>
@endpush

