<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Services\FreeAuditService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/**
 * A keresőknek szánt két fájl: a sitemap.xml (a nyitóoldal, az ingyenes eszközök, a GYIK és a jogi
 * oldalak) és a robots.txt (a bejelentkezett részek tiltásával és a sitemap hivatkozásával). A
 * robots.txt azért route, mert a sitemap abszolút URL-je a környezettől függ.
 */
class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $urls = [url('/'), route('register'), route('partners.show')];

        foreach (FreeAuditService::TOOLS as $tool) {
            $urls[] = route('tools.show', $tool);
        }

        foreach (['faq.index', 'impressum.index', 'legal-compliance::documents'] as $name) {
            if (Route::has($name)) {
                $urls[] = route($name);
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (array_unique($urls) as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>'."\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $disallowed = ['/admin', '/account', '/profile', '/monitors', '/alert-channels', '/status-pages', '/payment', '/subscription', '/billing', '/notifications', '/api'];

        $lines = ['User-agent: *', 'Allow: /'];
        foreach ($disallowed as $path) {
            $lines[] = 'Disallow: '.$path;
        }
        $lines[] = '';
        $lines[] = 'Sitemap: '.route('seo.sitemap');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
