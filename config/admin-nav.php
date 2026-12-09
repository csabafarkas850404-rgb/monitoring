<?php

/*
|--------------------------------------------------------------------------
| Admin navigáció - EGYETLEN forrás
|--------------------------------------------------------------------------
|
| Ez a fájl írja le, mely admin-funkciók melyik csoportba tartoznak, milyen
| jogosultság kell hozzájuk, és hol érhetők el - ezt használja:
| - App\Support\AdminNav (a lookup/gate-logika)
| - resources/views/components/admin-breadcrumb.blade.php (h1 + breadcrumb
|   MINDEN admin oldalon, lásd resources/views/layouts/app.blade.php)
| - resources/views/admin/group/show.blade.php (egy csoport csempéi)
| - resources/views/admin/dashboard.blade.php (a csoport-csempék)
|
| A tömb SORRENDJE számít: ez határozza meg a csoport-csempék sorrendjét a
| /admin oldalon (AdminNav::visibleGroups() ugyanebben a sorrendben adja
| vissza őket). A resources/views/partials/admin-nav.blade.php
| menüsorrendjét ez NEM vezérli automatikusan (az kézzel írt @if-eket
| használ, finomabb jogosultsági logikával) - ha itt megváltozik a
| sorrend/tartalom, ott is át kell nézni, hogy szinkronban maradjon.
|
| 'route': a csempe/link célja (route név).
| 'route_pattern': request()->routeIs() minta - ez dönti el, hogy a JELENLEG
|   megnyitott oldal ehhez az itemhez tartozik-e (pl. admin.reports.show is
|   ide esik, nem csak admin.reports.index).
| 'gate': 'superadmin' VAGY 'permission:<kulcs>' (lásd App\Enums\Role::
|   canAccessAdminPermission()) - App\Support\AdminNav::userCanAccessGate()
|   értelmezi.
| 'label'/'desc': teljes (namespace-elt) fordítási kulcs, __() -nek adható
|   közvetlenül, függetlenül attól, melyik csomag lang fájljából jön.
*/

// A 'docs' csoport itemjei a dokumentum-jegyzékből épülnek (config/admin-docs.php).
$docPages = (require __DIR__.'/admin-docs.php')['pages'];

$docItems = function (callable $filter) use ($docPages): array {
    $items = [];

    foreach ($docPages as $slug => $page) {
        if (! $filter($page)) {
            continue;
        }

        $items[] = [
            'route' => 'admin.docs.'.$slug,
            'route_pattern' => 'admin.docs.'.$slug,
            'label' => 'admin-docs.pages.'.$slug.'.title',
            'desc' => 'admin-docs.pages.'.$slug.'.summary',
            'icon' => $page['icon'],
            'color' => $page['color'],
            'gate' => 'superadmin',
            // Az al-oldalak a szülő oldalán szerepelnek csempeként, a csoport-oldalon nem.
            'tile' => ! isset($page['parent']),
        ];
    }

    return $items;
};

return [
    'accounts' => [
        'label' => 'admin.nav.groups.accounts',
        'desc' => 'admin.dashboard.group_descs.accounts',
        'icon' => 'bi-person-gear',
        'color' => 21,
        'items' => [
            ['route' => 'admin.users.index', 'route_pattern' => 'admin.users.*', 'label' => 'admin.nav.users', 'desc' => 'admin.dashboard.users_desc', 'icon' => 'bi-person-gear', 'color' => 14, 'gate' => 'permission:users'],
            // A lenti itemek VIZUÁLISAN ebbe a csoportba vannak sorolva, de
            // a gate-jük superadmin maradt - lásd nav.blade.php tetején
            // lévő komment ugyanerről (a "Felhasználók" itt az egyetlen,
            // amit a UserAdmin role is elér).
            ['route' => 'admin.error-reporter.index', 'route_pattern' => 'admin.error-reporter.*', 'label' => 'admin.nav.error_reporter', 'desc' => 'admin.dashboard.error_reporter_desc', 'icon' => 'bi-bug', 'color' => 8, 'gate' => 'superadmin'],
            ['route' => 'admin.reports.index', 'route_pattern' => 'admin.reports.*', 'label' => 'admin.nav.reports', 'desc' => 'admin.dashboard.reports_desc', 'icon' => 'bi-flag', 'color' => 9, 'gate' => 'superadmin'],
            ['route' => 'admin.support-tickets.index', 'route_pattern' => 'admin.support-tickets.*', 'label' => 'admin.nav.support_tickets', 'desc' => 'admin.dashboard.support_tickets_desc', 'icon' => 'bi-life-preserver', 'color' => 18, 'gate' => 'superadmin'],
            // Korábban önálló "Kommunikáció" csoport volt - ide lett
            // átsorolva, a csoport pedig megszűnt (üres lett volna nélküle).
            ['route' => 'admin.marketing.index', 'route_pattern' => 'admin.marketing.*', 'label' => 'admin.nav.marketing', 'desc' => 'admin.dashboard.marketing_desc', 'icon' => 'bi-megaphone', 'color' => 13, 'gate' => 'superadmin'],
            ['route' => 'admin.notifications.create', 'route_pattern' => 'admin.notifications.*', 'label' => 'admin.nav.notifications', 'desc' => 'admin.dashboard.notifications_desc', 'icon' => 'bi-bell', 'color' => 5, 'gate' => 'superadmin'],
        ],
    ],

    'finance' => [
        'label' => 'admin.nav.groups.finance',
        'desc' => 'admin.dashboard.group_descs.finance',
        'icon' => 'bi-cash-coin',
        'color' => 23,
        'items' => [
            ['route' => 'admin.refunds.index', 'route_pattern' => 'admin.refunds.*', 'label' => 'admin.nav.refunds', 'desc' => 'admin.dashboard.refunds_desc', 'icon' => 'bi-cash-coin', 'color' => 10, 'gate' => 'permission:billing'],
            ['route' => 'admin.transactions.index', 'route_pattern' => 'admin.transactions.*', 'label' => 'admin.nav.transactions', 'desc' => 'admin.dashboard.transactions_desc', 'icon' => 'bi-graph-up', 'color' => 16, 'gate' => 'permission:billing'],
            ['route' => 'admin.reconciliation.index', 'route_pattern' => 'admin.reconciliation.*', 'label' => 'admin.nav.reconciliation', 'desc' => 'admin.dashboard.reconciliation_desc', 'icon' => 'bi-calculator', 'color' => 11, 'gate' => 'permission:billing'],
            ['route' => 'admin.payout-reconciliation.index', 'route_pattern' => 'admin.payout-reconciliation.*', 'label' => 'admin.nav.payout_reconciliation', 'desc' => 'admin.dashboard.payout_reconciliation_desc', 'icon' => 'bi-bank', 'color' => 15, 'gate' => 'permission:billing'],
            ['route' => 'admin.aws-cost.index', 'route_pattern' => 'admin.aws-cost.*', 'label' => 'admin.nav.aws_cost', 'desc' => 'admin.dashboard.aws_cost_desc', 'icon' => 'bi-cloud-minus', 'color' => 21, 'gate' => 'permission:billing'],
        ],
    ],

    'moderation' => [
        'label' => 'admin.nav.groups.moderation',
        'desc' => 'admin.dashboard.group_descs.moderation',
        'icon' => 'bi-shield-check',
        'color' => 22,
        'items' => [
            ['route' => 'legal-compliance.admin::index', 'route_pattern' => 'legal-compliance.admin::*', 'label' => 'admin.nav.compliance', 'desc' => 'admin.dashboard.compliance_desc', 'icon' => 'bi-shield-check', 'color' => 7, 'gate' => 'superadmin'],
            ['route' => 'admin.faq.index', 'route_pattern' => 'admin.faq.*', 'label' => 'admin.nav.faq', 'desc' => 'admin.dashboard.faq_desc', 'icon' => 'bi-question-circle', 'color' => 19, 'gate' => 'superadmin'],
        ],
    ],

    // Csak a 4 "nyers" kérésenkénti napló (DB/cache/DynamoDB lekérdezés,
    // plusz ezek összefésült nézete) - lásd resources/views/partials/
    // admin-nav.blade.php ugyanerről a felosztásról szóló komment (a bal
    // sidebar ugyanígy 'logs' vs. 'monitoring' csoportra bontja ezt a 8
    // itemet, a lenti 'monitoring' csoporttal együtt).
    'logs' => [
        'label' => 'admin.nav.groups.logs',
        'desc' => 'admin.dashboard.group_descs.logs',
        'icon' => 'bi-journal-text',
        'color' => 20,
        'items' => [
            ['route' => 'admin.db-log.index', 'route_pattern' => 'admin.db-log.*', 'label' => 'admin.nav.db_logs', 'desc' => 'sql-cache-admin-log.db_logs_desc', 'icon' => 'bi-database', 'color' => 1, 'gate' => 'superadmin'],
            ['route' => 'admin.cache-log.index', 'route_pattern' => 'admin.cache-log.*', 'label' => 'admin.nav.cache_logs', 'desc' => 'sql-cache-admin-log.cache_logs_desc', 'icon' => 'bi-lightning-charge', 'color' => 2, 'gate' => 'superadmin'],
            ['route' => 'admin.dynamodb-log.index', 'route_pattern' => 'admin.dynamodb-log.*', 'label' => 'admin.nav.dynamodb_log', 'desc' => 'admin.dashboard.dynamodb_log_desc', 'icon' => 'bi-diagram-3', 'color' => 3, 'gate' => 'superadmin'],
            ['route' => 'admin.request-log.index', 'route_pattern' => 'admin.request-log.*', 'label' => 'admin.nav.request_log', 'desc' => 'admin.dashboard.request_log_desc', 'icon' => 'bi-journal-text', 'color' => 4, 'gate' => 'superadmin'],
        ],
    ],

    // A monitorozás-jellegű, nem kérésenkénti naplók (külső API, audit,
    // exceptions, napi statisztika) - lásd a fenti 'logs' csoport komment.
    'monitoring' => [
        'label' => 'admin.nav.groups.monitoring',
        'desc' => 'admin.dashboard.group_descs.monitoring',
        'icon' => 'bi-graph-up-arrow',
        'color' => 24,
        'items' => [
            // A route (routes/web.php) admin.permission:billing-hez van
            // kötve, NEM 'admin'-hoz (superadmin-only), mint a csoport többi
            // itemje - ez itt szándékosan tükrözi a valós hozzáférést (a
            // Role::canAccessAdminPermission() Superadminre is mindig true-t
            // ad, tehát ez nem szűkíti a superadmin hozzáférést).
            ['route' => 'admin.external-api-log.index', 'route_pattern' => 'admin.external-api-log.*', 'label' => 'admin.nav.external_api_log', 'desc' => 'admin.dashboard.external_api_log_desc', 'icon' => 'bi-arrow-left-right', 'color' => 17, 'gate' => 'permission:billing'],
            ['route' => 'admin.audit-logs.index', 'route_pattern' => 'admin.audit-logs.*', 'label' => 'admin.nav.audit_logs', 'desc' => 'admin.dashboard.audit_logs_desc', 'icon' => 'bi-clipboard-data', 'color' => 6, 'gate' => 'superadmin'],
            ['route' => 'admin.logged-events.index', 'route_pattern' => 'admin.logged-events.*', 'label' => 'admin.nav.logged_events', 'desc' => 'admin.dashboard.logged_events_desc', 'icon' => 'bi-terminal', 'color' => 12, 'gate' => 'superadmin'],
            ['route' => 'admin.daily-stats.index', 'route_pattern' => 'admin.daily-stats.*', 'label' => 'admin.nav.daily_stats', 'desc' => 'admin.dashboard.daily_stats_desc', 'icon' => 'bi-graph-up-arrow', 'color' => 24, 'gate' => 'superadmin'],
            ['route' => 'admin.ai-usage.index', 'route_pattern' => 'admin.ai-usage.*', 'label' => 'admin.nav.ai_usage', 'desc' => 'admin.dashboard.ai_usage_desc', 'icon' => 'bi-cpu', 'color' => 19, 'gate' => 'superadmin'],
            ['route' => 'admin.expirations.index', 'route_pattern' => 'admin.expirations.*', 'label' => 'admin.nav.expirations', 'desc' => 'admin.dashboard.expirations_desc', 'icon' => 'bi-calendar-x', 'color' => 9, 'gate' => 'superadmin'],
            ['route' => 'admin.aws-monitoring.index', 'route_pattern' => 'admin.aws-monitoring.*', 'label' => 'admin.nav.aws_monitoring', 'desc' => 'admin.dashboard.aws_monitoring_desc', 'icon' => 'bi-cloud-check', 'color' => 14, 'gate' => 'superadmin'],
        ],
    ],

    'guides' => [
        'label' => 'admin.nav.groups.guides',
        'desc' => 'admin.dashboard.group_descs.guides',
        'icon' => 'bi-signpost-2',
        'color' => 7,
        'items' => [
            ['route' => 'admin.guides.first-steps', 'route_pattern' => 'admin.guides.first-steps', 'label' => 'admin-guides.guides.first-steps.title', 'desc' => 'admin-guides.guides.first-steps.summary', 'icon' => 'bi-rocket-takeoff', 'color' => 7, 'gate' => 'superadmin'],
            ['route' => 'admin.guides.countries', 'route_pattern' => 'admin.guides.countries', 'label' => 'admin-guides.guides.countries.title', 'desc' => 'admin-guides.guides.countries.summary', 'icon' => 'bi-globe-europe-africa', 'color' => 15, 'gate' => 'superadmin'],
            ['route' => 'admin.guides.advertising', 'route_pattern' => 'admin.guides.advertising', 'label' => 'admin-guides.guides.advertising.title', 'desc' => 'admin-guides.guides.advertising.summary', 'icon' => 'bi-megaphone', 'color' => 9, 'gate' => 'superadmin'],
        ],
    ],

    // A dokumentumok (lásd config/admin-docs.php): az itemek a jegyzékből
    // épülnek, a feliratok az admin-docs lang fájlból jönnek. A 'docs'
    // csoport első itemje az áttekintő oldal, a többi egy-egy dokumentum. Az
    // admin funkciók leírásai ('nav_group' => 'features') SZÁNDÉKOSAN nem
    // kapnak itt saját menüpontot (hogy a menü áttekinthető maradjon) - ott
    // az adott admin oldal breadcrumbja alatt, összecsukható kártyaként
    // jelennek meg (lásd resources/views/components/admin-guide.blade.php,
    // App\Support\AdminDocs), és onnan ("Megnyitás a dokumentációban" link)
    // vagy a /admin/docs áttekintő oldalról (a saját témakör-szekciójukban,
    // lásd config/admin-docs.php 'sections') érhetők el.
    'docs' => [
        'label' => 'admin.nav.groups.docs',
        'desc' => 'admin.dashboard.group_descs.docs',
        'icon' => 'bi-journal-text',
        'color' => 20,
        'items' => [
            ['route' => 'admin.docs.index', 'route_pattern' => 'admin.docs.index', 'label' => 'admin-docs.overview.title', 'desc' => 'admin-docs.overview.summary', 'icon' => 'bi-journal-bookmark', 'color' => 20, 'gate' => 'superadmin'],
            ...$docItems(fn (array $page): bool => ($page['nav_group'] ?? null) !== 'features'),
        ],
    ],

    'test' => [
        'label' => 'admin.nav.test',
        'desc' => 'admin.dashboard.group_descs.test',
        'icon' => 'bi-tools',
        'color' => 25,
        'items' => [
            ['route' => 'admin.test.social-login.index', 'route_pattern' => 'admin.test.social-login.*', 'label' => 'admin.nav.test_social_login', 'desc' => 'admin.help.test_social_login.what', 'icon' => 'bi-google', 'color' => 12, 'gate' => 'superadmin'],
            ['route' => 'admin.test.stripe-payment.index', 'route_pattern' => 'admin.test.stripe-payment.*', 'label' => 'admin.nav.test_stripe_payment', 'desc' => 'admin.help.test_stripe_payment.what', 'icon' => 'bi-credit-card', 'color' => 13, 'gate' => 'superadmin'],
            ['route' => 'admin.test.sms.index', 'route_pattern' => 'admin.test.sms.*', 'label' => 'admin.nav.test_sms', 'desc' => 'admin.help.test_sms.what', 'icon' => 'bi-chat-dots', 'color' => 6, 'gate' => 'superadmin'],
            ['route' => 'admin.test.error-reporter.index', 'route_pattern' => 'admin.test.error-reporter.*', 'label' => 'admin.nav.test_error_reporter', 'desc' => 'admin.help.test_error_reporter.what', 'icon' => 'bi-bug', 'color' => 8, 'gate' => 'superadmin'],
            // 'only_env': csak ebben az APP_ENV-ben látszik (lásd AdminNav::groups()).
            ['route' => 'admin.test.local-reset.index', 'route_pattern' => 'admin.test.local-reset.*', 'label' => 'admin.nav.test_local_reset', 'desc' => 'admin.help.test_local_reset.what', 'icon' => 'bi-trash3', 'color' => 8, 'gate' => 'superadmin', 'only_env' => 'local'],
        ],
    ],
];
