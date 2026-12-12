@props(['plan'])

{{--
    A csomag monitoring-funkcióinak rövid listája a /payment csomagválasztó kártyáin (a számok a
    SubscriptionPlan metódusaiból jönnek, így a lista sosem tér el a valós korlátoktól).
--}}
@php
    $minutes = intdiv($plan->minCheckIntervalSeconds(), 60);
    $channels = match ($plan->value) {
        'free' => 'channels_email',
        'standard' => 'channels_chat',
        default => 'channels_webhook',
    };
@endphp

<div {{ $attributes->class(['text-start']) }}>
    <p class="text-muted small text-center">{{ __('monitoring.plan.description.'.$plan->value) }}</p>
    <ul class="list-unstyled small mb-0">
        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ __('monitoring.plan.features.monitors', ['count' => $plan->monitorLimit()]) }}</li>
        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ __('monitoring.plan.features.custom_checks', ['count' => $plan->customCheckLimit()]) }}</li>
        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ $minutes === 1 ? __('monitoring.plan.features.interval_1') : __('monitoring.plan.features.interval', ['minutes' => $minutes]) }}</li>
        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ $plan->auditIntervalDays() === 1 ? __('monitoring.plan.features.audit_daily') : __('monitoring.plan.features.audit_weekly') }}</li>
        @if ($plan->auditSitemapPages() > 0)
            <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ __('monitoring.plan.features.audit_sitemap', ['pages' => $plan->auditSitemapPages()]) }}</li>
        @endif
        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ __('monitoring.plan.features.'.$channels) }}</li>
        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ $plan->statusPageLimit() === null ? __('monitoring.plan.features.status_pages_unlimited') : __('monitoring.plan.features.status_pages', ['count' => $plan->statusPageLimit()]) }}</li>
        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ __('monitoring.plan.features.retention', ['days' => $plan->resultRetentionDays()]) }}</li>
    </ul>
</div>
