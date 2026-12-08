{{-- A nyitóoldal monitoring-szekciói (a base welcome.blade.php hős-, bemutatkozó és funkció-szekciója után). --}}
<section class="my-5" aria-labelledby="landing-tools">
    <h2 id="landing-tools" class="welcome-section-title">{{ __('monitoring.landing.tools_title') }}</h2>
    <p class="text-body-secondary">{{ __('monitoring.landing.tools_text') }}</p>
    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
        @foreach (\App\Domain\Monitoring\Services\FreeAuditService::TOOLS as $tool)
            <div class="col">
                <a href="{{ route('tools.show', $tool) }}" class="card h-100 text-decoration-none">
                    <div class="card-body">
                        <h3 class="h6 text-body-emphasis">{{ __('monitoring.tools.items.'.$tool.'.name') }}</h3>
                        <p class="small text-body-secondary mb-2">{{ __('monitoring.tools.items.'.$tool.'.intro') }}</p>
                        <span class="small">{{ __('monitoring.landing.tools_try') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
</section>

<section class="my-5" aria-labelledby="landing-agency">
    <div class="row g-4 align-items-center">
        <div class="col-12 col-lg-5">
            <h2 id="landing-agency" class="welcome-section-title">{{ __('monitoring.landing.agency_title') }}</h2>
            <p class="text-body-secondary">{{ __('monitoring.landing.agency_text') }}</p>
        </div>
        <div class="col-12 col-lg-7">
            {{-- Illusztráció példa-adatokkal (nem valódi képernyőkép), kisegítő technológiának kihagyva. --}}
            <figure class="mb-0">
                <div class="card" aria-hidden="true">
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-3 mb-3">
                            @foreach ([[48, 'success', 'healthy'], [2, 'warning', 'warning'], [0, 'danger', 'critical']] as [$count, $color, $band])
                                <span class="d-inline-flex align-items-center gap-2"><span class="badge text-bg-{{ $color }} fs-6">{{ $count }}</span> {{ __('monitoring.health.'.$band) }}</span>
                            @endforeach
                        </div>
                        <ul class="list-group list-group-flush">
                            @foreach ([[1, 94, 'success'], [2, 76, 'warning'], [3, 98, 'success']] as [$n, $score, $color])
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span>{{ __('monitoring.landing.agency_sample_'.$n) }}</span>
                                    <span class="badge text-bg-{{ $color }}">{{ $score }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <figcaption class="small text-body-secondary mt-2">{{ __('monitoring.landing.agency_caption') }}</figcaption>
            </figure>
        </div>
    </div>
</section>

<section class="my-5" aria-labelledby="landing-pricing">
    <h2 id="landing-pricing" class="welcome-section-title">{{ __('monitoring.landing.pricing_title') }}</h2>
    <p class="text-body-secondary">{{ __('monitoring.landing.pricing_text') }}</p>
    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
        @foreach (\App\Enums\SubscriptionPlan::cases() as $plan)
            @php
                $amount = $plan === \App\Enums\SubscriptionPlan::Free ? null : config('stripe-products.ladders.subscription.tiers.'.$plan->value.'.amount_huf');
            @endphp
            <div class="col">
                <div class="card h-100 {{ $plan->isRecommended() ? 'border-primary shadow-sm' : '' }}">
                    <div class="card-body d-flex flex-column text-center">
                        <h3 class="h5">{{ $plan->label() }}</h3>
                        <p class="fs-4 fw-bold mb-3">
                            @if ($amount === null)
                                {{ __('monitoring.landing.pricing_free') }}
                            @else
                                {{ number_format((int) $amount, 0, ',', ' ') }} <span class="fs-6 text-muted fw-normal">{{ __('monitoring.landing.pricing_per_month') }}</span>
                            @endif
                        </p>
                        <x-monitoring.plan-features :plan="$plan" class="flex-grow-1 mb-3" />
                        <a href="{{ route('register') }}" class="btn {{ $plan->isRecommended() ? 'btn-primary' : 'btn-outline-primary' }}">{{ __('monitoring.landing.pricing_cta') }}</a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</section>

<section class="my-5" aria-labelledby="landing-faq">
    <h2 id="landing-faq" class="welcome-section-title">{{ __('monitoring.landing.faq_title') }}</h2>
    @foreach (range(1, 5) as $n)
        <details class="card mb-2">
            <summary class="card-body py-3 fw-semibold">{{ __('monitoring.landing.faq.q'.$n) }}</summary>
            <div class="card-body pt-0 text-body-secondary">{{ __('monitoring.landing.faq.a'.$n) }}</div>
        </details>
    @endforeach
</section>
