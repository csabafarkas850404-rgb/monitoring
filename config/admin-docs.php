<?php

/*
|--------------------------------------------------------------------------
| Admin dokumentáció (/admin/docs) - EGYETLEN forrás
|--------------------------------------------------------------------------
|
| A statikus dokumentációs oldalak jegyzéke - ezt használja:
| - App\Http\Controllers\Admin\AdminDocController (index + show),
| - routes/web.php (egy route / oldal: admin.docs.{slug}),
| - config/admin-nav.php (a 'docs' menücsoport itemjei, így a breadcrumb és a
|   csoport-oldal is működik).
|
| Az oldalak tartalma resources/views/admin/docs/pages/{slug}.blade.php
| (a közös részek: resources/views/admin/docs/partials/*). A fejlécekhez
| tartozó horgonyokat és az oldal almenüjét (tartalomjegyzékét) az
| App\Support\DocHeadings generálja a kirenderelt HTML h2/h3 elemeiből.
|
| 'sections': a bal oldali menü és az áttekintő oldal csoportjai (a sorrend
|   számít). A feliratok: lang/{hu,en}/admin-docs.php 'sections'.
| 'pages': slug => ['section' => szekció-kulcs, 'parent' => szülő oldal slugja
|   (opcionális: a szülő oldal alá tartozó al-oldal - a menüben behúzva, a szülő
|   oldalán csempeként, a szekció-listákon és a csoport-oldalon nem önálló
|   csempe), 'icon' => bi- class,
|   'color' => 1-25 (admin csempe-szín)]. A címek és összefoglalók:
|   lang/{hu,en}/admin-docs.php 'pages.{slug}.title'/'summary'. A sorrend számít.
|   Az admin funkciók leírásainál ('nav_group' => 'features') továbbá:
|   'routes' => az admin route-nevek (fnmatch minták), amikhez a leírás tartozik
|   - ezeken az admin oldalakon a breadcrumb alatt összecsukható kártyában is
|   megjelenik (App\Support\AdminDocs, components/admin-guide.blade.php);
|   'admin_route' => az admin oldal belépő route-ja (a leírásból ide vezet a link).
|   A 'features' oldalak SZÁNDÉKOSAN nem kapnak saját itemet az admin
|   menüben (csak a fenti összecsukható kártyán és a /admin/docs áttekintő
|   oldal saját szekciójukon keresztül érhetők el) - lásd config/
|   admin-nav.php 'docs' csoportjának kommentjét.
| Új oldalnál: ide felvenni, a két lang fájlba a feliratokat, és létrehozni a
| view-t - az AdminDocControllerTest minden hiányt jelez.
*/

return [
    'sections' => ['operations', 'infrastructure', 'modules', 'legal', 'admin-accounts', 'admin-finance', 'admin-moderation', 'admin-logs', 'admin-monitoring', 'admin-other'],

    'pages' => [
        'deploy' => ['section' => 'operations', 'icon' => 'bi-rocket-takeoff', 'color' => 9],
        'deploy-local' => ['section' => 'operations', 'parent' => 'deploy', 'icon' => 'bi-laptop', 'color' => 7],
        'deploy-development' => ['section' => 'operations', 'parent' => 'deploy', 'icon' => 'bi-hdd-stack', 'color' => 14],
        'deploy-production' => ['section' => 'operations', 'parent' => 'deploy', 'icon' => 'bi-cloud-check', 'color' => 22],
        'expansion-country' => ['section' => 'operations', 'icon' => 'bi-geo-alt', 'color' => 20],
        'expansion-region' => ['section' => 'operations', 'icon' => 'bi-globe2', 'color' => 25],
        'queue' => ['section' => 'operations', 'icon' => 'bi-collection', 'color' => 12],
        'opcache' => ['section' => 'operations', 'icon' => 'bi-speedometer2', 'color' => 11],
        'assets' => ['section' => 'operations', 'icon' => 'bi-images', 'color' => 15],
        'todo' => ['section' => 'operations', 'icon' => 'bi-list-check', 'color' => 5],

        'database' => ['section' => 'infrastructure', 'icon' => 'bi-database', 'color' => 1],
        'databases' => ['section' => 'infrastructure', 'parent' => 'database', 'icon' => 'bi-database-gear', 'color' => 1],
        'aurora' => ['section' => 'infrastructure', 'parent' => 'database', 'icon' => 'bi-hdd-network', 'color' => 2],
        'request-io' => ['section' => 'infrastructure', 'icon' => 'bi-diagram-3', 'color' => 3],
        'aws' => ['section' => 'infrastructure', 'icon' => 'bi-cloud', 'color' => 17],
        'aws-s3-setup' => ['section' => 'infrastructure', 'parent' => 'aws', 'icon' => 'bi-cloud-arrow-up', 'color' => 17],
        'aws-sms-setup' => ['section' => 'infrastructure', 'parent' => 'aws', 'icon' => 'bi-chat-dots', 'color' => 6],
        'aws-costs' => ['section' => 'infrastructure', 'parent' => 'aws', 'icon' => 'bi-currency-dollar', 'color' => 16],
        'aws-cost-explorer-setup' => ['section' => 'infrastructure', 'parent' => 'aws', 'icon' => 'bi-cash-stack', 'color' => 16],
        'monitoring' => ['section' => 'modules', 'icon' => 'bi-activity', 'color' => 14],
        'auth' => ['section' => 'modules', 'icon' => 'bi-person-lock', 'color' => 7],
        'api' => ['section' => 'modules', 'icon' => 'bi-phone', 'color' => 7],
        'notifications' => ['section' => 'modules', 'icon' => 'bi-bell', 'color' => 5],
        'emails' => ['section' => 'modules', 'icon' => 'bi-envelope', 'color' => 18],
        'payments' => ['section' => 'modules', 'icon' => 'bi-wallet2', 'color' => 13],
        'payment' => ['section' => 'modules', 'parent' => 'payments', 'icon' => 'bi-credit-card', 'color' => 13],
        'invoicing' => ['section' => 'modules', 'parent' => 'payments', 'icon' => 'bi-receipt', 'color' => 10],
        'refund-policy' => ['section' => 'modules', 'parent' => 'payments', 'icon' => 'bi-arrow-counterclockwise', 'color' => 23],
        'account-deletion' => ['section' => 'modules', 'icon' => 'bi-person-x', 'color' => 9],
        'ai-integrations' => ['section' => 'modules', 'icon' => 'bi-cpu', 'color' => 19],
        'events' => ['section' => 'modules', 'icon' => 'bi-lightning', 'color' => 6],
        'fcm-social-login' => ['section' => 'modules', 'icon' => 'bi-google', 'color' => 12],

        'login-privacy-checklist' => ['section' => 'legal', 'icon' => 'bi-shield-lock', 'color' => 7],
        'refund-aszf-checklist' => ['section' => 'legal', 'icon' => 'bi-file-earmark-text', 'color' => 8],
        'refund-prelaunch-legal-checklist' => ['section' => 'legal', 'icon' => 'bi-briefcase', 'color' => 22],
        'admin-users' => ['section' => 'admin-accounts', 'nav_group' => 'features', 'icon' => 'bi-person-gear', 'color' => 14, 'admin_route' => 'admin.users.index', 'routes' => ['admin.users.*']],
        'admin-error-reporter' => ['section' => 'admin-accounts', 'nav_group' => 'features', 'icon' => 'bi-bug', 'color' => 8, 'admin_route' => 'admin.error-reporter.index', 'routes' => ['admin.error-reporter.*']],
        'admin-reports' => ['section' => 'admin-accounts', 'nav_group' => 'features', 'icon' => 'bi-flag', 'color' => 9, 'admin_route' => 'admin.reports.index', 'routes' => ['admin.reports.*']],
        'admin-support-tickets' => ['section' => 'admin-accounts', 'nav_group' => 'features', 'icon' => 'bi-life-preserver', 'color' => 18, 'admin_route' => 'admin.support-tickets.index', 'routes' => ['admin.support-tickets.*']],
        'admin-notifications' => ['section' => 'admin-accounts', 'nav_group' => 'features', 'icon' => 'bi-bell', 'color' => 5, 'admin_route' => 'admin.notifications.create', 'routes' => ['admin.notifications.*']],
        'admin-refunds' => ['section' => 'admin-finance', 'nav_group' => 'features', 'icon' => 'bi-cash-coin', 'color' => 10, 'admin_route' => 'admin.refunds.index', 'routes' => ['admin.refunds.*']],
        'admin-transactions' => ['section' => 'admin-finance', 'nav_group' => 'features', 'icon' => 'bi-graph-up', 'color' => 10, 'admin_route' => 'admin.transactions.index', 'routes' => ['admin.transactions.*']],
        'admin-reconciliation' => ['section' => 'admin-finance', 'nav_group' => 'features', 'icon' => 'bi-receipt-cutoff', 'color' => 10, 'admin_route' => 'admin.reconciliation.index', 'routes' => ['admin.reconciliation.*']],
        'admin-payout-reconciliation' => ['section' => 'admin-finance', 'nav_group' => 'features', 'icon' => 'bi-bank', 'color' => 10, 'admin_route' => 'admin.payout-reconciliation.index', 'routes' => ['admin.payout-reconciliation.*']],
        'admin-aws-cost' => ['section' => 'admin-finance', 'nav_group' => 'features', 'icon' => 'bi-cloud-minus', 'color' => 21, 'admin_route' => 'admin.aws-cost.index', 'routes' => ['admin.aws-cost.*']],
        'admin-compliance' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-shield-check', 'color' => 7, 'admin_route' => 'legal-compliance.admin::index', 'routes' => ['legal-compliance.admin::*']],
        'admin-faq' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-question-circle', 'color' => 19, 'admin_route' => 'admin.faq.index', 'routes' => ['admin.faq.*']],
        'admin-db-logs' => ['section' => 'admin-logs', 'nav_group' => 'features', 'icon' => 'bi-database', 'color' => 1, 'admin_route' => 'admin.db-log.index', 'routes' => ['admin.db-log.*']],
        'admin-cache-logs' => ['section' => 'admin-logs', 'nav_group' => 'features', 'icon' => 'bi-lightning-charge', 'color' => 2, 'admin_route' => 'admin.cache-log.index', 'routes' => ['admin.cache-log.*']],
        'admin-dynamodb-log' => ['section' => 'admin-logs', 'nav_group' => 'features', 'icon' => 'bi-diagram-3', 'color' => 3, 'admin_route' => 'admin.dynamodb-log.index', 'routes' => ['admin.dynamodb-log.*']],
        'admin-request-log' => ['section' => 'admin-logs', 'nav_group' => 'features', 'icon' => 'bi-journal-text', 'color' => 4, 'admin_route' => 'admin.request-log.index', 'routes' => ['admin.request-log.*']],
        'admin-external-api-log' => ['section' => 'admin-logs', 'nav_group' => 'features', 'icon' => 'bi-arrow-left-right', 'color' => 17, 'admin_route' => 'admin.external-api-log.index', 'routes' => ['admin.external-api-log.*']],
        'admin-audit-logs' => ['section' => 'admin-logs', 'nav_group' => 'features', 'icon' => 'bi-clipboard-data', 'color' => 6, 'admin_route' => 'admin.audit-logs.index', 'routes' => ['admin.audit-logs.*']],
        'admin-logged-events' => ['section' => 'admin-logs', 'nav_group' => 'features', 'icon' => 'bi-terminal', 'color' => 12, 'admin_route' => 'admin.logged-events.index', 'routes' => ['admin.logged-events.*']],
        'admin-daily-stats' => ['section' => 'admin-monitoring', 'nav_group' => 'features', 'icon' => 'bi-graph-up-arrow', 'color' => 24, 'admin_route' => 'admin.daily-stats.index', 'routes' => ['admin.daily-stats.*']],
        'admin-marketing' => ['section' => 'admin-accounts', 'nav_group' => 'features', 'icon' => 'bi-megaphone', 'color' => 13, 'admin_route' => 'admin.marketing.index', 'routes' => ['admin.marketing.*']],
        'admin-ai-usage' => ['section' => 'admin-monitoring', 'nav_group' => 'features', 'icon' => 'bi-cpu', 'color' => 19, 'admin_route' => 'admin.ai-usage.index', 'routes' => ['admin.ai-usage.*']],
        'admin-expirations' => ['section' => 'admin-monitoring', 'nav_group' => 'features', 'icon' => 'bi-calendar-x', 'color' => 9, 'admin_route' => 'admin.expirations.index', 'routes' => ['admin.expirations.*']],
        'admin-aws-monitoring' => ['section' => 'admin-monitoring', 'nav_group' => 'features', 'icon' => 'bi-cloud-check', 'color' => 14, 'admin_route' => 'admin.aws-monitoring.index', 'routes' => ['admin.aws-monitoring.*']],
        'admin-dashboard' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-speedometer2', 'color' => 20, 'admin_route' => 'admin.dashboard', 'routes' => ['admin.dashboard', 'admin.group.*']],
        'admin-guides' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-signpost-split', 'color' => 15, 'admin_route' => 'admin.guides.first-steps', 'routes' => ['admin.guides.*']],
        'admin-test-social-login' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-google', 'color' => 12, 'admin_route' => 'admin.test.social-login.index', 'routes' => ['admin.test.social-login.*']],
        'admin-test-stripe-payment' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-credit-card', 'color' => 13, 'admin_route' => 'admin.test.stripe-payment.index', 'routes' => ['admin.test.stripe-payment.*']],
        'admin-test-sms' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-chat-dots', 'color' => 6, 'admin_route' => 'admin.test.sms.index', 'routes' => ['admin.test.sms.*']],
        'admin-test-error-reporter' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-bug', 'color' => 8, 'admin_route' => 'admin.test.error-reporter.index', 'routes' => ['admin.test.error-reporter.*']],
        'admin-test-local-reset' => ['section' => 'admin-other', 'nav_group' => 'features', 'icon' => 'bi-trash3', 'color' => 8, 'admin_route' => 'admin.test.local-reset.index', 'routes' => ['admin.test.local-reset.*']],
    ],
];
