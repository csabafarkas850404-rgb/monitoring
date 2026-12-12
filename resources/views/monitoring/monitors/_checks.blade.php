{{-- A monitor részletoldalának "Egyedi ellenőrzések" kártyája: a weboldal saját állapot-végpontjai. Csak HTTP-típusú monitornál jelenik meg. --}}
<section class="card mb-4" aria-labelledby="checks-title">
    <div class="card-body">
        <h2 id="checks-title" class="h5 text-primary"><i class="bi bi-heart-pulse" aria-hidden="true"></i> {{ __('monitoring.checks.title') }}</h2>
        <p class="text-body-secondary small mb-2">{{ __('monitoring.checks.intro') }}</p>
        <p class="small mb-3">{{ __('monitoring.checks.usage', ['count' => $checks->count(), 'limit' => $checkLimit, 'plan' => $plan->label()]) }}</p>

        @if ($checks->isEmpty())
            <p class="text-body-secondary">{{ __('monitoring.checks.none') }}</p>
        @else
            <div class="table-responsive mb-3">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('monitoring.checks.col_name') }}</th>
                            <th scope="col">{{ __('monitoring.checks.col_path') }}</th>
                            <th scope="col">{{ __('monitoring.checks.col_status') }}</th>
                            <th scope="col">{{ __('monitoring.checks.col_last') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('monitoring.checks.details') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($checks as $check)
                            @php
                                $color = ['up' => 'success', 'degraded' => 'warning', 'down' => 'danger', 'pending' => 'secondary'][$check->status->value];
                            @endphp
                            <tr>
                                <th scope="row" class="fw-semibold">{{ $check->name }}</th>
                                <td><code class="text-break">{{ $check->path }}</code></td>
                                <td>
                                    @if ($loop->index >= $checkLimit)
                                        <span class="badge text-bg-secondary">{{ __('monitoring.checks.over_plan') }}</span>
                                    @else
                                        <span class="badge text-bg-{{ $color }}">{{ $check->status->label() }}</span>
                                    @endif
                                </td>
                                <td class="small">
                                    {{ $check->last_checked_at ? $check->last_checked_at->diffForHumans() : __('monitoring.checks.never') }}
                                    @if ($check->last_error)
                                        <div class="text-danger">{{ $errors_presenter->describe($check->last_error) }}</div>
                                    @endif
                                </td>
                                <td class="text-end"><a href="{{ route('monitors.checks.show', [$monitor, $check]) }}" class="btn btn-sm btn-outline-primary">{{ __('monitoring.checks.details') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($checks->count() < $checkLimit)
            <h3 class="h6">{{ __('monitoring.checks.add_title') }}</h3>
            <form method="POST" action="{{ route('monitors.checks.store', $monitor) }}">
                @csrf
                @include('monitoring.checks._fields', ['check' => new \App\Models\MonitorCheck, 'prefix' => 'new_check'])
                <button type="submit" class="btn btn-primary mt-3"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('monitoring.checks.add_button') }}</button>
            </form>
        @else
            <p class="small text-body-secondary mb-0">{{ __('monitoring.checks.limit_hint') }} <a href="{{ route('payment.choose') }}">{{ __('monitoring.plan.upgrade') }}</a></p>
        @endif
    </div>
</section>
