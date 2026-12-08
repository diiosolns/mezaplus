{{-- One offer in the list (ADR-0018). --}}
<a href="{{ route('customer.offers.show', ['restaurant' => $tenant->slug, 'campaign' => $offer->public_id] + $query) }}" class="card card-link mb-2 text-reset text-decoration-none">
    @if ($offer->banner)
        <img src="{{ route('customer.media', ['restaurant' => $tenant->slug, 'media' => $offer->banner->public_id, 'variant' => 'thumb']) }}" alt="" class="card-img-top object-fit-cover" style="aspect-ratio: 16 / 6" loading="lazy" decoding="async">
    @endif
    <div class="card-body">
        <div class="d-flex align-items-start gap-2">
            <div class="me-auto">
                <div class="fw-bold">{{ $offer->title }}</div>
                @if ($offer->offer_type->isPersonal())
                    <span class="badge bg-purple-lt mb-1"><i class="ti ti-star" aria-hidden="true"></i> {{ __('Just for you') }}</span>
                @elseif ($offer->audience === \App\Enums\Campaign\CampaignAudience::Verified)
                    <span class="badge bg-azure-lt mb-1"><i class="ti ti-user-check" aria-hidden="true"></i> {{ __('Verified customers') }}</span>
                @endif
                <div class="fw-semibold"><i class="ti ti-gift" aria-hidden="true"></i> {{ \App\Support\Campaign\OfferText::reward($offer) }}</div>
            </div>
            <i class="ti ti-chevron-right mt-1" aria-hidden="true"></i>
        </div>
        @if ($schedule = \App\Support\Campaign\OfferText::schedule($offer))
            <div class="small text-secondary mt-1"><i class="ti ti-clock" aria-hidden="true"></i> {{ $schedule }}</div>
        @endif
        @isset($eligibility)
            @unless ($eligibility->eligible)
                <div class="small text-secondary mt-1">{{ $eligibility->message }}</div>
            @endunless
        @endisset
    </div>
</a>
