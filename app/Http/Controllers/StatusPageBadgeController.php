<?php

namespace App\Http\Controllers;

use App\Models\StatusPage;
use App\Services\StatusPageData;
use Illuminate\Http\Response;

/**
 * A státuszoldalhoz tartozó beágyazható SVG-jelvények (állapot és 90 napos uptime), amelyeket a tulajdonos a
 * saját weboldalára vagy README-jébe tehet. Csak a nyilvános, jelszó nélküli oldalé: a jelszavas vagy nem
 * publikus oldal jelvénye 404, hogy az oldal léte se derüljön ki. Session és süti nélkül fut (lásd
 * routes/monitoring.php), a tartalom a státuszoldal rövid cache-éből jön.
 */
class StatusPageBadgeController extends Controller
{
    /** A böngésző/CDN ennyi ideig tarthatja meg a jelvényt (mp). */
    private const int MAX_AGE = 300;

    public function status(string $slug, StatusPageData $data): Response
    {
        $status = $data->for($this->embeddablePage($slug))['overall'];

        $color = match ($status) {
            'operational' => '#2e7d32',
            'degraded' => '#b26a00',
            'outage' => '#c62828',
            'maintenance' => '#1565c0',
            default => '#616161',
        };

        return $this->svg(__('monitoring.badge.status'), __('monitoring.status_page.overall.'.$status), $color);
    }

    public function uptime(string $slug, StatusPageData $data): Response
    {
        $values = array_values(array_filter(
            array_column($data->for($this->embeddablePage($slug))['monitors'], 'uptime'),
            fn (mixed $uptime): bool => $uptime !== null,
        ));
        $uptime = $values === [] ? null : round(array_sum($values) / count($values), 2);

        $color = match (true) {
            $uptime === null => '#616161',
            $uptime >= 99.9 => '#2e7d32',
            $uptime >= 99 => '#558b2f',
            $uptime >= 95 => '#b26a00',
            default => '#c62828',
        };

        return $this->svg(__('monitoring.badge.uptime', ['days' => StatusPageData::DAYS]), $uptime === null ? __('monitoring.badge.no_data') : $uptime.'%', $color);
    }

    private function embeddablePage(string $slug): StatusPage
    {
        $page = StatusPage::query()->where('slug', $slug)->first();

        abort_if($page === null || ! $page->is_public || $page->isPasswordProtected(), 404);

        return $page;
    }

    private function svg(string $label, string $value, string $color): Response
    {
        return response(view('monitoring.public.badge', [
            'label' => $label,
            'value' => $value,
            'color' => $color,
            // A betűtípus (Verdana 11px) átlagos karakterszélessége alapján becsült szélességek.
            'labelWidth' => $this->width($label),
            'valueWidth' => $this->width($value),
        ])->render(), 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age='.self::MAX_AGE,
        ]);
    }

    private function width(string $text): int
    {
        return (int) ceil(mb_strlen($text) * 6.6) + 14;
    }
}
