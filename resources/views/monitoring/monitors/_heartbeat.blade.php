{{-- A heartbeat monitor részletoldali kártyája: a titkos jelzés-cím és a beépítési példák (cron, Laravel scheduler, PHP, Node.js). --}}
@php
    $pingUrl = $monitor->heartbeatPingUrl();
    $deadline = $monitor->heartbeatDeadline();
    $samples = [
        'cron' => '0 * * * * /path/to/job.sh && curl -fsS -m 10 --retry 3 '.$pingUrl.' > /dev/null',
        'scheduler' => "\$schedule->command('backup:run')->hourly()->pingOnSuccess('".$pingUrl."');",
        'php' => "// a feladat legvégén, siker esetén\nfile_get_contents('".$pingUrl."');",
        'node' => "// a feladat legvégén, siker esetén (Node.js 18+)\nawait fetch('".$pingUrl."');",
    ];
@endphp
<section class="card mb-4" aria-labelledby="heartbeat-title">
    <div class="card-body">
        <h2 id="heartbeat-title" class="h5 text-primary"><i class="bi bi-activity" aria-hidden="true"></i> {{ __('monitoring.heartbeat.title') }}</h2>
        <p class="text-body-secondary small">{{ __('monitoring.heartbeat.intro') }}</p>

        <label for="heartbeat-url" class="form-label fw-semibold">{{ __('monitoring.heartbeat.url_label') }}</label>
        <div class="input-group mb-2">
            <input type="text" id="heartbeat-url" class="form-control font-monospace" value="{{ $pingUrl }}" readonly>
        </div>
        <p class="small text-body-secondary">{{ __('monitoring.heartbeat.url_help') }}</p>

        <dl class="row small mb-3">
            <dt class="col-sm-3">{{ __('monitoring.heartbeat.last_ping') }}</dt>
            <dd class="col-sm-9">{{ $monitor->last_ping_at ? $monitor->last_ping_at->diffForHumans() : __('monitoring.heartbeat.never') }}</dd>
            <dt class="col-sm-3">{{ __('monitoring.heartbeat.deadline') }}</dt>
            <dd class="col-sm-9">{{ $deadline ? \App\Support\LocalTime::of($deadline, $displayTimezone)->format('Y-m-d H:i') : '-' }}</dd>
        </dl>

        <h3 class="h6">{{ __('monitoring.heartbeat.examples') }}</h3>
        @foreach ($samples as $key => $sample)
            <p class="small fw-semibold mb-1 mt-3">{{ __('monitoring.heartbeat.example_'.$key) }}</p>
            <pre class="bg-body-tertiary border rounded p-3 small mb-0"><code>{{ $sample }}</code></pre>
        @endforeach

        <form method="POST" action="{{ route('monitors.heartbeat-token', $monitor) }}" class="mt-4" data-confirm="{{ __('monitoring.heartbeat.regenerate_confirm') }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> {{ __('monitoring.heartbeat.regenerate') }}</button>
        </form>
    </div>
</section>
