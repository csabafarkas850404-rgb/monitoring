<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A App\Http\Middleware\BlockKnownBots (lásd ott) üres/ismert bot
        // User-Agent-tel érkező kéréseket 403-mal utasít el - a teszt-kliens
        // alapból NEM küld User-Agent fejlécet, ez itt egy valósághű
        // böngésző UA-t ad minden tesztnek, hogy ne kelljen minden egyes,
        // az érintett (auth) végpontokat hívó tesztben külön beállítani. A
        // BlockKnownBots-ot ténylegesen tesztelő esetek ezt felülírják egy
        // konkrét bot UA-ra.
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');

        // Symfony\Component\HttpFoundation\Request::create() (amit a
        // teszt-kliens HTTP hívásai alapból használnak) egy hardkódolt
        // "en-us,en;q=0.5" Accept-Language fejlécet ad minden kérésnek,
        // amíg a teszt explicit felül nem írja - enélkül a
        // ApplyWebLocale middleware-je
        // (lásd config/language-selector.php "default_locale" => "hu")
        // minden cookie/header nélküli tesztkérést hallgatólagosan angolra
        // állítana, holott az app valódi (böngészőt használó) alapértelmezett
        // nyelve magyar - ez a valósághű alapérték ugyanazt a mintát követi,
        // mint a fenti User-Agent fejléc.
        $this->withHeader('Accept-Language', 'hu');

        // Egyetlen teszt se érje el a valódi AWS S3-at - a QUEUE_CONNECTION
        // itt "sync" (lásd phpunit.xml), tehát App\Jobs\RecordHybridAuditLogJob
        // (App\Traits\HasQueuedAudits-en keresztül, bármelyik auditált
        // modell created/updated/deleted eseményén) szinkron módon lefut
        // minden egyes teszt közben, amíg csak létrehoz/módosít/töröl egy
        // ilyen modellt - enélkül minden ilyen teszt valódi S3 hívást
        // indítana.
        Storage::fake('s3_audits');
    }
}
