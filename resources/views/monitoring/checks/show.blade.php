@extends('layouts.app')

@section('content')
@php
    $color = ['up' => 'success', 'degraded' => 'warning', 'down' => 'danger', 'pending' => 'secondary'][$check->status->value];
    $errors_presenter = app(\App\Support\MonitorErrorPresenter::class);
    $tokenHeader = \App\Models\MonitorCheck::TOKEN_HEADER;
    $curl = "curl -i -H '{$tokenHeader}: {$check->token}' '{$check->fullUrl()}'";
@endphp
<div class="container">
    <x-page-header :title="$check->name" :description="$check->fullUrl()">
        <x-slot:actions>
            <span class="badge text-bg-{{ $color }} fs-6">{{ $check->status->label() }}</span>
            <form method="POST" action="{{ route('monitors.checks.run', [$monitor, $check]) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-play-fill" aria-hidden="true"></i> {{ __('monitoring.checks.run_test') }}</button>
            </form>
            <form method="POST" action="{{ route('monitors.checks.destroy', [$monitor, $check]) }}" class="d-inline" data-confirm="{{ __('monitoring.checks.delete_confirm') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i> {{ __('monitoring.checks.delete') }}</button>
            </form>
        </x-slot:actions>
    </x-page-header>

    <p class="small text-body-secondary">
        <a href="{{ route('monitors.show', $monitor) }}" class="text-decoration-none"><i class="bi bi-arrow-left" aria-hidden="true"></i> {{ __('monitoring.checks.back', ['monitor' => $monitor->name]) }}</a>
        &middot; {{ __('monitoring.checks.last_run') }}: {{ $check->last_checked_at ? $check->last_checked_at->diffForHumans() : __('monitoring.checks.never') }}
        @if ($check->last_status_code !== null)
            &middot; HTTP {{ $check->last_status_code }}
        @endif
        @if ($check->last_response_time_ms !== null)
            &middot; {{ $check->last_response_time_ms }} ms
        @endif
    </p>

    @if ($check->last_error)
        <div class="alert alert-danger" role="alert">{{ __('monitoring.checks.last_error') }}: {{ $errors_presenter->describe($check->last_error) }}</div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-6">
            <section class="card h-100" aria-labelledby="settings-title">
                <div class="card-body">
                    <h2 id="settings-title" class="h5 text-primary">{{ __('monitoring.checks.settings_title') }}</h2>
                    <x-required-note />
                    <form method="POST" action="{{ route('monitors.checks.update', [$monitor, $check]) }}">
                        @csrf
                        @method('PATCH')
                        @include('monitoring.checks._fields', ['prefix' => 'check'])
                        <button type="submit" class="btn btn-primary mt-3">{{ __('monitoring.checks.save') }}</button>
                    </form>
                </div>
            </section>
        </div>
        <div class="col-12 col-lg-6">
            <section class="card h-100" aria-labelledby="token-title">
                <div class="card-body">
                    <h2 id="token-title" class="h5 text-primary"><i class="bi bi-key" aria-hidden="true"></i> {{ __('monitoring.checks.token_title') }}</h2>
                    <p class="small text-body-secondary">{{ __('monitoring.checks.token_help', ['header' => $tokenHeader]) }}</p>
                    <label for="check-token" class="form-label small">{{ __('monitoring.checks.token_label') }}</label>
                    <input type="text" id="check-token" class="form-control font-monospace mb-3" value="{{ $check->token }}" readonly dir="ltr">
                    <form method="POST" action="{{ route('monitors.checks.token', [$monitor, $check]) }}" data-confirm="{{ __('monitoring.checks.token_regenerate_confirm') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> {{ __('monitoring.checks.token_regenerate') }}</button>
                    </form>
                    <hr>
                    <h3 class="h6">{{ __('monitoring.checks.curl_title') }}</h3>
                    <pre class="bg-body-tertiary border rounded p-2 small mb-2" dir="ltr"><code>{{ $curl }}</code></pre>
                    <p class="small text-body-secondary mb-0">{{ __('monitoring.checks.firewall') }} <a href="{{ route('bot.show') }}">{{ __('monitoring.checks.firewall_link') }}</a></p>
                </div>
            </section>
        </div>
    </div>

    <section class="card mb-4" aria-labelledby="guide-title">
        <div class="card-body">
            <h2 id="guide-title" class="h5 text-primary"><i class="bi bi-code-slash" aria-hidden="true"></i> {{ __('monitoring.checks.guide_title') }}</h2>
            <p>{{ __('monitoring.checks.guide_intro') }}</p>
            <ol>
                <li>{{ __('monitoring.checks.guide_step_token', ['header' => $tokenHeader]) }}</li>
                <li>{{ __('monitoring.checks.guide_step_verify', ['header' => $tokenHeader]) }}</li>
                <li>{{ __('monitoring.checks.guide_step_check') }}</li>
                <li>{{ __('monitoring.checks.guide_step_respond') }}</li>
            </ol>

            <ul class="nav nav-tabs" id="guide-tabs" role="tablist">
                <li class="nav-item" role="presentation"><button class="nav-link active" id="tab-laravel" data-bs-toggle="tab" data-bs-target="#pane-laravel" type="button" role="tab" aria-controls="pane-laravel" aria-selected="true">Laravel</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="tab-php" data-bs-toggle="tab" data-bs-target="#pane-php" type="button" role="tab" aria-controls="pane-php" aria-selected="false">{{ __('monitoring.checks.tab_php') }}</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="tab-node" data-bs-toggle="tab" data-bs-target="#pane-node" type="button" role="tab" aria-controls="pane-node" aria-selected="false">Node.js</button></li>
            </ul>
            <div class="tab-content border border-top-0 rounded-bottom p-3">
                <div class="tab-pane fade show active" id="pane-laravel" role="tabpanel" aria-labelledby="tab-laravel" tabindex="0">
                    <p class="small text-body-secondary">{{ __('monitoring.checks.laravel_note') }}</p>
                    @verbatim
<pre class="bg-body-tertiary border rounded p-3 small" dir="ltr"><code>// .env
MONITORING_TOKEN=paste-the-token-here

// config/services.php
'monitoring_token' =&gt; env('MONITORING_TOKEN'),

// routes/web.php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

function monitoringTokenIsValid(Request $request): bool
{
    $expected = (string) config('services.monitoring_token');

    return $expected !== ''
        &amp;&amp; hash_equals($expected, (string) $request-&gt;header('X-Monitoring-Token'));
}

Route::get('/health/db', function (Request $request) {
    abort_unless(monitoringTokenIsValid($request), 404);

    try {
        DB::select('select 1');
    } catch (\Throwable) {
        return response()-&gt;json(['status' =&gt; 'error'], 503);
    }

    return response()-&gt;json(['status' =&gt; 'ok']);
});

Route::get('/health/redis', function (Request $request) {
    abort_unless(monitoringTokenIsValid($request), 404);

    try {
        Redis::connection()-&gt;ping();
    } catch (\Throwable) {
        return response()-&gt;json(['status' =&gt; 'error'], 503);
    }

    return response()-&gt;json(['status' =&gt; 'ok']);
});</code></pre>
                    @endverbatim
                </div>
                <div class="tab-pane fade" id="pane-php" role="tabpanel" aria-labelledby="tab-php" tabindex="0">
                    <p class="small text-body-secondary">{{ __('monitoring.checks.php_note') }}</p>
                    @verbatim
<pre class="bg-body-tertiary border rounded p-3 small" dir="ltr"><code>&lt;?php
// health-db.php - the token comes from the server environment, never from the source code
$expected = (string) getenv('MONITORING_TOKEN');
$given = (string) ($_SERVER['HTTP_X_MONITORING_TOKEN'] ?? '');

if ($expected === '' || ! hash_equals($expected, $given)) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/json');

try {
    // Database: a short connection timeout keeps the check fast
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=app', 'db_user', 'db_password', [
        PDO::ATTR_TIMEOUT =&gt; 3,
        PDO::ATTR_ERRMODE =&gt; PDO::ERRMODE_EXCEPTION,
    ]);
    $pdo-&gt;query('SELECT 1');

    // Redis (phpredis extension) instead of / besides the database:
    // $redis = new Redis();
    // $redis-&gt;connect('127.0.0.1', 6379, 2.0);
    // $redis-&gt;ping();

    echo json_encode(['status' =&gt; 'ok']);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['status' =&gt; 'error']); // never echo $e-&gt;getMessage()
}</code></pre>
                    @endverbatim
                </div>
                <div class="tab-pane fade" id="pane-node" role="tabpanel" aria-labelledby="tab-node" tabindex="0">
                    <p class="small text-body-secondary">{{ __('monitoring.checks.node_note') }}</p>
                    @verbatim
<pre class="bg-body-tertiary border rounded p-3 small" dir="ltr"><code>// npm install express mysql2 ioredis
const crypto = require('crypto');
const express = require('express');
const mysql = require('mysql2/promise');
const Redis = require('ioredis');

const app = express();
const db = mysql.createPool({ host: '127.0.0.1', user: 'db_user', password: 'db_password', database: 'app', connectTimeout: 3000 });
const redis = new Redis({ host: '127.0.0.1', connectTimeout: 2000, maxRetriesPerRequest: 1 });

function tokenIsValid(req) {
  const expected = Buffer.from(process.env.MONITORING_TOKEN || '');
  const given = Buffer.from(req.get('X-Monitoring-Token') || '');

  return expected.length &gt; 0 &amp;&amp; expected.length === given.length &amp;&amp; crypto.timingSafeEqual(expected, given);
}

function healthEndpoint(check) {
  return async (req, res) =&gt; {
    if (! tokenIsValid(req)) {
      return res.sendStatus(404);
    }

    try {
      await check();
      res.json({ status: 'ok' });
    } catch (error) {
      res.status(503).json({ status: 'error' }); // never send error.message
    }
  };
}

app.get('/health/db', healthEndpoint(() =&gt; db.query('SELECT 1')));
app.get('/health/redis', healthEndpoint(() =&gt; redis.ping()));

app.listen(3000);</code></pre>
                    @endverbatim
                </div>
            </div>
            <p class="small text-body-secondary mt-3 mb-0">{{ __('monitoring.checks.guide_tip') }}</p>
        </div>
    </section>
</div>
@endsection
