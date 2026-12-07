<?php

namespace App\Domain\Monitoring\Audit;

use Dom\HTMLDocument;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Throwable;

/**
 * Egy oldal azonos hostra mutató (belső) linkjeit gyűjti ki abszolút URL-ként,
 * kódismétlés és fragmentumok nélkül, a megadott darabszámig. A mailto:, tel:,
 * javascript: és a csak # linkek kimaradnak.
 */
class LinkExtractor
{
    /**
     * @return list<string>
     */
    public function internalLinks(HTMLDocument $document, string $pageUrl, int $limit): array
    {
        $base = Utils::uriFor($pageUrl);
        $baseHost = strtolower($base->getHost());
        $links = [];

        foreach ($document->querySelectorAll('a[href]') as $anchor) {
            $href = trim($anchor->getAttribute('href') ?? '');

            if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|javascript|data|sms):/i', $href) === 1) {
                continue;
            }

            try {
                $resolved = UriResolver::resolve($base, Utils::uriFor($href))->withFragment('');
            } catch (Throwable) {
                continue;
            }

            if (! in_array($resolved->getScheme(), ['http', 'https'], true) || strtolower($resolved->getHost()) !== $baseHost) {
                continue;
            }

            $links[(string) $resolved] = true;

            if (count($links) >= $limit) {
                break;
            }
        }

        return array_keys($links);
    }
}
