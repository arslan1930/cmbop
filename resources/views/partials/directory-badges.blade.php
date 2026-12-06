{{-- Homepage-only directory badges. Keep each snippet as raw HTML so Blade does not escape it. --}}
<div class="slb-directory-badges" role="group" aria-label="Directory listings">
    {!! '<a target="_blank" rel="noopener" href="https://findstack.com/products/seolinkbuildings/reviews"><img alt="SEOLinkBuildings on Findstack" width="180" height="56" src="https://findstack.com/badges/seolinkbuildings.svg" loading="lazy" /></a>' !!}
    {!! '<a href="https://productwatch.io/products/seolinkbuildings?utm_source=badge" target="_blank"><img src="https://productwatch.io/backend/api/v1/badge/featured?productId=461bc10a-1844-4e36-9ea7-00d537401124&darkMode=false" alt="SEOLinkBuildings" style="max-width: 250px;" /></a>' !!}
    {!! '<a href="https://auraplusplus.com/projects/seolinkbuildings" target="_blank" rel="noopener" title="View this project on Aura++">
  <img src="https://auraplusplus.com/images/badges/featured-on-light.svg" alt="Featured on Aura++" width="150" height="44" />
</a>' !!}
    {!! '<!-- TheWebLink Widget - verified-badge -->
<script src="https://theweblink.vercel.app/widget.js" defer></script>
<div id="twl-widget-verified-badge" data-twl-widget data-twl-listing-id="cmxbvnvt100097w8l2ipu0aec" data-twl-type="verified-badge"></div>' !!}
</div>
@once
    <style>
        .slb-directory-badges {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            align-items: center;
            gap: 12px;
            padding: 1rem 1rem 0.35rem;
        }
        .slb-directory-badges a {
            display: inline-flex;
            align-items: center;
            line-height: 0;
        }
        .slb-directory-badges img {
            display: block;
            height: 40px;
            width: auto;
            max-width: 180px !important;
        }
        /* Reserve space so the empty/loading TheWebLink mount does not collapse the strip. */
        #twl-widget-verified-badge {
            min-height: 40px;
            min-width: 140px;
        }
    </style>
@endonce
