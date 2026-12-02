<?php

namespace App\Support;

/**
 * A queue-nevek egy helyen. Az éles queue-worker task minden csoportot
 * KÜLÖN konténerben (külön `queue:work` folyamatban) dolgoz fel - lásd
 * booker-commands deploy/deploy.sh és booker-infra ecs_queue_worker.tf -,
 * így egy lassú külső hívás (Billingo, Claude) nem tartja fel a leveleket,
 * a push-értesítéseket és az audit-naplót. Korábban egyetlen folyamat
 * szigorú prioritással dolgozta fel az összeset.
 *
 * A DEFAULT-ot nem kell külön megadni: az onQueue() nélküli jobok oda
 * kerülnek (config('queue.connections.*.queue')).
 */
final class Queues
{
    public const string DEFAULT = 'default';

    /**
     * A levelek, amikre a user a képernyő előtt vár: belépési link, MFA- és
     * azonosító kód, email-aktiválás, jelszó-visszaállítás, email-csere.
     * Saját worker-folyamat dolgozza fel (nem várnak a default sor
     * tömegjobjai mögött), és a SES fojtásakor (lásd a notificationök
     * backoff()-ját) a job újrapróbálkozik, nem a webkérés hasal el. Korábban a
     * belépési link és a kódok szinkron, a webkérésben mentek ki.
     */
    public const string MAIL = 'mail';

    /** Az audit-napló írása (RecordHybridAuditLogJob) - nagy darabszám, gyors jobok. */
    public const string AUDIT_LOGS = 'audit-logs';

    /** Multi-region üzenetküldés címzett-oldali írása (WriteCrossRegionMessageJob). */
    public const string CROSS_REGION_MESSAGES = 'cross-region-messages';

    /**
     * Külső, lassú API-t hívó jobok (Billingo-számlázás, Claude) - egy-egy
     * job másodpercekig is futhat, és újrapróbálkozik.
     */
    public const string EXTERNAL = 'external';
}
