@extends('layouts.app')

@section('content')
    <div class="container">
        <x-form-section :title="trans('legal-compliance.headings.region_change_detected')" :description="trans('legal-compliance.region_check_intro')">
            <x-slot:aside>
                <x-form-note icon="globe2" :title="trans('legal-compliance.region_check_aside_why_title')">
                    {{ trans('legal-compliance.region_check_aside_why_text') }}
                </x-form-note>
            </x-slot:aside>

            <div class="region-detected" role="status">
                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                <div>
                    <span class="region-detected__label">{{ trans('legal-compliance.region_check_detected_label') }}</span>
                    <strong class="region-detected__value">{{ $region }}</strong>
                </div>
            </div>

            <p class="fw-semibold mb-3">{{ $defaultAvailable ? trans('legal-compliance.is_region_temp_or_permanent', ['region' => $region]) : trans('legal-compliance.region_default_unavailable') }}</p>

            <form action="{{ route('legal-compliance::region.store') }}" method="POST">
                @csrf

                <div class="d-grid gap-3">
                    @if($defaultAvailable)
                        <div>
                            <button type="submit" class="btn btn-primary w-100" name="locationType" value="default" aria-describedby="region-permanent-hint">
                                <i class="bi bi-house-door me-1" aria-hidden="true"></i> {{ trans('legal-compliance.region_is_permanent') }}
                            </button>
                            <div id="region-permanent-hint" class="form-text mt-1">{{ trans('legal-compliance.region_is_permanent_hint') }}</div>
                        </div>
                    @endif

                    <div>
                        <button type="submit" class="btn {{ $defaultAvailable ? 'btn-outline-primary' : 'btn-primary' }} w-100" name="locationType" value="temp" aria-describedby="region-temp-hint">
                            <i class="bi bi-airplane me-1" aria-hidden="true"></i> {{ trans('legal-compliance.region_is_temp') }}
                        </button>
                        <div id="region-temp-hint" class="form-text mt-1">{{ trans('legal-compliance.region_is_temp_hint') }}</div>
                    </div>
                </div>
            </form>
        </x-form-section>
    </div>
@endsection
