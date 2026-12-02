<?php

namespace App\Services;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\File;

/**
 * A jogi dokumentum admin form Trix WYSIWYG szerkesztőjéből érkező HTML
 * tisztítása, mielőtt LegalDocumentCountry::content-ként elmentődik.
 *
 * Ez NEM opcionális kényelmi lépés: a legal-compliance.template nézet a
 * content mezőt raw kimenettel ({!! !!}) illeszti a publikált, S3-ra
 * feltöltött, MINDEN felhasználó által megnyitható statikus HTML-be - a
 * whitelist-alapú tisztítás nélkül ez tárolt XSS lenne. A HTML.Allowed
 * lista szándékosan pontosan a Trix alapértelmezett toolbar-jának valós
 * kimenetét fedi (div/blockquote/h1/pre/ul/ol/li blokk szinten,
 * strong/em/del/a[href] inline szinten - se <p>, se <span>, se <b>/<i> nem
 * keletkezik Trixből), nem egy általános "megengedő" HTML-whitelistet.
 */
class LegalDocumentSanitizer
{
    public function sanitize(string $html): string
    {
        $cacheDir = storage_path('app/htmlpurifier-cache');
        File::ensureDirectoryExists($cacheDir);

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', 'div,br,strong,em,del,a[href],ul,ol,li,blockquote,pre,h1');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('Cache.SerializerPath', $cacheDir);

        return (new HTMLPurifier($config))->purify($html);
    }
}
