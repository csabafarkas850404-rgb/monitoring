<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Egy kirenderelt admin dokumentáció-oldal (resources/views/admin/docs/pages/*)
 * fejléceinek feldolgozása: minden h2/h3/h4 kap egy stabil horgony-azonosítót
 * (id) és egy "#" hivatkozást, a h2/h3 fejlécekből pedig megépül az oldal
 * almenüje (tartalomjegyzéke) - így a statikus oldalak szerzőjének nem kell
 * kézzel horgonyt és tartalomjegyzéket írnia, és a hosszú oldalak
 * (REQUEST_IO, PRODUCTION stb.) is navigálhatók.
 *
 * Azonosító-séma: a számozott fejlécek ("1.4b Meglévő...") az oldalon belüli
 * hivatkozásokhoz (pl. "lásd 1.4b pont") "s1-4b" azonosítót kapnak; a
 * számozatlanok a szövegükből képzett, ékezet nélküli slugot. Egy már
 * megadott id=... megmarad. Az ütköző azonosítók sorszámot kapnak (-2, -3).
 * A data-toc="false" attribútumú fejléc kap azonosítót, de nem kerül az
 * almenübe (pl. az összesítő táblázat csoportcímei, amelyeket a részletes
 * rész ugyanilyen című fejlécei már lefednek).
 */
class DocHeadings
{
    /**
     * @return array{html: string, toc: list<array{id: string, text: string, level: int}>}
     */
    public static function process(string $html): array
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><div id="doc-root">'.$html.'</div>', LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();

        $used = [];
        $toc = [];

        foreach ((new DOMXPath($document))->query('//h2 | //h3 | //h4') as $heading) {
            /** @var DOMElement $heading */
            $text = trim($heading->textContent);
            $id = $heading->getAttribute('id') ?: self::idFor($text);
            $id = self::unique($id, $used);
            $used[$id] = true;

            $heading->setAttribute('id', $id);
            $heading->setAttribute('class', trim($heading->getAttribute('class').' doc-heading'));

            $anchor = $document->createElement('a', '#');
            $anchor->setAttribute('href', '#'.$id);
            $anchor->setAttribute('class', 'doc-anchor');
            $anchor->setAttribute('aria-label', $text);
            $heading->appendChild($anchor);

            $level = (int) substr($heading->tagName, 1);

            if ($level <= 3 && $heading->getAttribute('data-toc') !== 'false') {
                $toc[] = ['id' => $id, 'text' => $text, 'level' => $level];
            }
        }

        $out = '';

        foreach ($document->getElementById('doc-root')->childNodes as $node) {
            $out .= $document->saveHTML($node);
        }

        return ['html' => $out, 'toc' => $toc];
    }

    public static function idFor(string $text): string
    {
        if (preg_match('/^(\d+(?:\.\d+)?[a-z]?)\.?\s/u', $text.' ', $match)) {
            return 's'.str_replace('.', '-', $match[1]);
        }

        return Str::slug($text) ?: 'resz';
    }

    /**
     * @param  array<string, true>  $used
     */
    private static function unique(string $id, array $used): string
    {
        $candidate = $id;

        for ($i = 2; isset($used[$candidate]); $i++) {
            $candidate = $id.'-'.$i;
        }

        return $candidate;
    }
}
