{{--
    A napi statisztika (admin/daily-stats) pénznemenkénti fizetés-badge-ei -
    ugyanaz a markup kellett szó szerint megegyezve az összegző panelen és a
    táblázat soronkénti celláiban, csak a badge class (egymás mellett
    tördelve az összegzőben, soronként egymás alatt a táblázatban) tér el.
    `data`: array<string, array{volume?: int, count?: int, unique_users?: int}>
    (pénznem => összeg) - `?? 0` minden mezőn, mert a táblázat-soros híváskor
    (`$stat->payments_by_currency`) hiányozhatnak kulcsok egy régebbi napnál.
--}}
@props(['data' => [], 'badgeClass' => 'bg-success mb-1 me-1'])

@forelse ($data as $currency => $currencySummary)
    <span class="badge {{ $badgeClass }}">
        {{ $currency }}: {{ number_format($currencySummary['volume'] ?? 0, 0, ',', ' ') }}
        ({{ __('admin.daily_stats.payment_count', ['count' => $currencySummary['count'] ?? 0, 'users' => $currencySummary['unique_users'] ?? 0]) }})
    </span>
@empty
    <span class="text-muted">{{ __('admin.daily_stats.no_payments') }}</span>
@endforelse
