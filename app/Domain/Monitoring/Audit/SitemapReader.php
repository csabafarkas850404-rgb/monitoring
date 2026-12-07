<?php

namespace App\Domain\Monitoring\Audit;

use Dom\XMLDocument;
use Throwable;

/**
 * Egy sitemap.xml tartalmából kinyeri az oldal-URL-eket (urlset/url/loc) és a további sitemapek
 * címeit (sitemapindex/sitemap/loc). Hibás XML-nél üres eredményt ad.
 */
class SitemapReader
{
    /**
     * @return array{pages: list<string>, sitemaps: list<string>}
     */
    public function read(string $xml): array
    {
        $result = ['pages' => [], 'sitemaps' => []];

        try {
            $document = XMLDocument::createFromString($xml, LIBXML_NOERROR | LIBXML_NONET);
        } catch (Throwable) {
            return $result;
        }

        foreach ($document->getElementsByTagName('loc') as $loc) {
            $url = trim($loc->textContent);
            $parent = strtolower($loc->parentNode->nodeName);

            if ($url === '') {
                continue;
            }

            if ($parent === 'sitemap') {
                $result['sitemaps'][] = $url;
            } elseif ($parent === 'url') {
                $result['pages'][] = $url;
            }
        }

        return $result;
    }
}
