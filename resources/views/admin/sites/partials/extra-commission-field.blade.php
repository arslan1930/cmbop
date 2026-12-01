@php
    $canEditExtraCommission = \App\Models\Site::hasSitesColumn('extra_commission_percent');
    $fees = app(\App\Services\PlatformFeeService::class);
    $publisherPrice = round((float) old_text('price', $site->price), 2);
    $extraPercent = old('extra_commission_percent', $site->extraCommissionPercent());
    $extraPercent = is_numeric($extraPercent) ? (float) $extraPercent : 0.0;
    $standardList = $site->usesPartnerRetailPrice()
        ? round((float) $site->slb_price_publish_eur, 2)
        : $fees->advertiserBase($publisherPrice);
    $advertiserPreview = $fees->applyExtraToListPrice($standardList, $publisherPrice, $extraPercent);
@endphp
@if($canEditExtraCommission)
<div class="col-md-8">
    <label class="form-label fw-semibold" for="extra_commission_percent">Extra commission (%)</label>
    <input type="number" id="extra_commission_percent" name="extra_commission_percent"
           class="form-control @error('extra_commission_percent') is-invalid @enderror"
           min="0" max="999.99" step="0.01"
           value="{{ old('extra_commission_percent', $site->extra_commission_percent) }}"
           placeholder="0">
    <div class="form-text">
        Admin only. Percent of the publisher listed price, added on top of the standard platform fee
        (15% under €100, then 13% / 12% / 10%). Blank or 0 keeps current behaviour.
        Advertisers see only the final price; publishers never see this markup.
    </div>
    @error('extra_commission_percent')<div class="invalid-feedback">{{ $message }}</div>@enderror
    <div id="extra-commission-preview"
         class="small mt-2 p-2 rounded"
         style="background:#e6f5f5;color:#1a585e;"
         data-slb-price="{{ $site->usesPartnerRetailPrice() ? number_format((float) $site->slb_price_publish_eur, 2, '.', '') : '' }}"
         data-fee-tiers="{{ json_encode($fees->feeTiers()) }}">
        Advertiser price: <strong>€{{ number_format($advertiserPreview, 2) }}</strong>
        <span class="text-muted">(publisher €{{ number_format($publisherPrice, 2) }}
            + standard fee €{{ number_format(max(0, $standardList - $publisherPrice), 2) }}
            @if($extraPercent > 0)
                + extra €{{ number_format($fees->extraAmountForBase($publisherPrice, $extraPercent), 2) }}
            @endif
            )</span>
    </div>
</div>
<script>
(function () {
    const priceInput = document.getElementById('price');
    const extraInput = document.getElementById('extra_commission_percent');
    const preview = document.getElementById('extra-commission-preview');
    if (!priceInput || !extraInput || !preview) return;

    const tiers = JSON.parse(preview.getAttribute('data-fee-tiers') || '[]');
    const slbRaw = preview.getAttribute('data-slb-price') || '';
    const slb = slbRaw !== '' ? parseFloat(slbRaw) : 0;

    function round2(n) {
        return Math.round((Number(n) + Number.EPSILON) * 100) / 100;
    }
    function feePercentForBase(base) {
        const b = Math.max(0, Number(base) || 0);
        for (let i = 0; i < tiers.length; i++) {
            const tier = tiers[i];
            if (b < Number(tier.min)) continue;
            if (tier.max !== null && b > Number(tier.max)) continue;
            return Number(tier.percent);
        }
        return tiers.length ? Number(tiers[tiers.length - 1].percent) : 15;
    }
    function render() {
        const publisher = round2(Math.max(0, parseFloat(priceInput.value) || 0));
        const extraPct = round2(Math.max(0, parseFloat(extraInput.value) || 0));
        const feePct = feePercentForBase(publisher);
        const standardFee = round2(publisher * feePct / 100);
        const standardList = slb > 0 ? round2(slb) : round2(publisher + standardFee);
        const extra = round2(publisher * extraPct / 100);
        const advertiser = round2(standardList + extra);
        const feeShown = slb > 0 ? round2(Math.max(0, standardList - publisher)) : standardFee;
        let extraBit = '';
        if (extraPct > 0) {
            extraBit = ' + extra €' + extra.toFixed(2);
        }
        preview.innerHTML = 'Advertiser price: <strong>€' + advertiser.toFixed(2) + '</strong>'
            + ' <span class="text-muted">(publisher €' + publisher.toFixed(2)
            + ' + standard fee €' + feeShown.toFixed(2)
            + extraBit + ')</span>';
    }
    priceInput.addEventListener('input', render);
    extraInput.addEventListener('input', render);
})();
</script>
@endif
