@include('admin.docs.partials.aws-ref', ['services' => ['databases', 'dynamodb']])
<p>Az adatok több tárolóban élnek, régiónként eltérő hatókörrel: a <strong>MySQL</strong> (Aurora) az összes régiót kiszolgáló közös cluster, a <strong>PostgreSQL</strong> (PostGIS) a helyadatokat tartja régiónként, a <strong>DynamoDB</strong> a chat-, match-, értesítés-, fizetési- és audit-adatokat, a <strong>Redis</strong> a cache-t, a sessiont, a queue-t és a pub/sub-ot.</p>
<ul>
<li>Az <a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a> oldal azt írja le, melyik modell melyik kapcsolatot használja, hogyan oszlanak meg a régiók között, és tartalmazza a lekérdezés-átvizsgálások eredményét.</li>
<li>Az <a href="{{ route('admin.docs.aurora') }}">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a> oldal a MySQL olvasó/író végpontjának szétválasztását, a lokális replikációt és az Aurora Serverless v2 élesítési teendőit foglalja össze.</li>
<li>Hogy egy-egy útvonal pontosan milyen adatbázis- és Redis-műveleteket futtat, a <a href="{{ route('admin.docs.request-io') }}">{{ __('admin-docs.pages.request-io.title', [], 'hu') }}</a> oldalon látható.</li>
</ul>
