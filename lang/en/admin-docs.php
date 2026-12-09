<?php

// Labels of the admin "Documentation" (App\Http\Controllers\Admin\AdminDocController,
// config/admin-docs.php): page titles and summaries (menu, tiles, breadcrumb)
// and section names. The page BODIES are Hungarian only
// (resources/views/admin/docs/pages).

return [
    'overview' => [
        'title' => 'Overview',
        'summary' => 'The documents by topic: installation and operations, infrastructure, modules, legal checklists. (The document bodies are in Hungarian.)',
    ],

    'guide' => [
        'title' => 'Detailed description',
        'subtitle' => 'business and developer description, cautions, dependencies',
        'open_in_docs' => 'Open in the documentation (with table of contents)',
    ],

    'ui' => [
        'open_admin_page' => 'Open the admin page',
        'menu' => 'Menu',
        'toc' => 'On this page',
        'pager' => 'Pagination',
        'scroll_top' => 'Scroll to top of page',
    ],

    'sections' => [
        'operations' => 'Installation and operations',
        'infrastructure' => 'Database and infrastructure',
        'modules' => 'Modules',
        'legal' => 'Legal checklists',
        'admin-accounts' => 'Admin: users and support',
        'admin-finance' => 'Admin: finance',
        'admin-moderation' => 'Admin: moderation and compliance',
        'admin-logs' => 'Admin: per-request logs',
        'admin-monitoring' => 'Admin: monitoring and operations',
        'admin-other' => 'Admin: dashboard, guides, tests',
    ],

    'pages' => [
        'database' => [
            'title' => 'Database',
            'summary' => 'Which data lives in which store (MySQL, PostgreSQL, DynamoDB, Redis), and the MySQL read/write split (Aurora).',
        ],
        'aws' => [
            'title' => 'AWS',
            'summary' => 'All AWS settings in one place: setup and cost of the AWS services in use (S3, DynamoDB, SNS, SES, SQS, CloudWatch, Cost Explorer, etc.), per-environment usage and infra setup.',
        ],
        'payments' => [
            'title' => 'Payments and invoicing',
            'summary' => 'Payment-related documents: Stripe payments, invoicing (Billingo) and refund rules.',
        ],
        'deploy' => [
            'title' => 'Installation/Updates',
            'summary' => 'Overview of the branches, the CI and the deploy flow; the local, development and production environments are reachable from here.',
        ],
        'deploy-local' => [
            'title' => 'Local',
            'summary' => 'Setting the project up from scratch with Docker: prerequisites, .env, HTTPS, creating tables, tests, troubleshooting.',
        ],
        'deploy-development' => [
            'title' => 'Development',
            'summary' => 'The development environment (booker-infra-dev): deploy, differences from production, and the terraform plan guide.',
        ],
        'deploy-production' => [
            'title' => 'Production',
            'summary' => 'Blocking items and a section-by-section checklist for the production (AWS) launch.',
        ],
        'expansion-country' => [
            'title' => 'New country in an existing region',
            'summary' => 'What to do when opening a new country in an already running legal region (e.g. EU): business, legal, tax and invoicing, code, infrastructure, order and testing.',
        ],
        'expansion-region' => [
            'title' => 'Launching a new region',
            'summary' => 'What to do when launching a new legal region (e.g. US, UK, AU) and, if needed, a new data centre: decisions, legal, tax, code, infrastructure, operations, order.',
        ],
        'queue' => [
            'title' => 'Queue worker',
            'summary' => 'The queues, running and checking the worker locally and in production.',
        ],
        'opcache' => [
            'title' => 'OPcache',
            'summary' => 'Tuning OPcache at container level (local and production), verification, common mistakes.',
        ],
        'assets' => [
            'title' => 'Static assets (S3)',
            'summary' => 'Serving the Vite build and images locally or from S3/CDN, uploading and verifying.',
        ],
        'todo' => [
            'title' => 'Open to-dos',
            'summary' => 'Tasks that are still open and need a human/business decision.',
        ],
        'databases' => [
            'title' => 'Database connections',
            'summary' => 'Which data lives in which store (MySQL, PostgreSQL, DynamoDB, Redis), by region, and the query reviews.',
        ],
        'aurora' => [
            'title' => 'MySQL read/write split (Aurora)',
            'summary' => 'Separating the reader/writer endpoints, local replication and the Aurora Serverless v2 go-live tasks.',
        ],
        'request-io' => [
            'title' => 'Request I/O map',
            'summary' => 'Which route runs which MySQL, PostgreSQL, Redis and DynamoDB operations (a measured snapshot).',
        ],
        'aws-s3-setup' => [
            'title' => 'Setting up AWS S3',
            'summary' => 'Setting up the S3 bucket, the IAM policy and keys for local testing.',
        ],
        'aws-sms-setup' => [
            'title' => 'AWS SNS: setting up SMS sending',
            'summary' => 'AWS-side steps and costs for real SMS sending (SNS): IAM permission, spend limit, sandbox, local and pre-prod use.',
        ],
        'aws-costs' => [
            'title' => 'AWS costs per environment',
            'summary' => 'Estimated monthly AWS cost for local, development and production, itemised, and where to see the actual bill.',
        ],
        'aws-cost-explorer-setup' => [
            'title' => 'AWS Cost Explorer',
            'summary' => 'Preparing the monthly AWS cost query for comparison with Stripe revenue (planned).',
        ],
        'auth' => [
            'title' => 'Sign-in and authentication',
            'summary' => 'Sign-in methods, mandatory activation, password re-confirmation, admin MFA, the middleware chain and the JWT API.',
        ],
        'api' => [
            'title' => 'Mobile API',
            'summary' => 'Principles of /api/v1, headers (language, app version), the unified error format and error codes, access gates and the endpoint list.',
        ],
        'notifications' => [
            'title' => 'Notifications',
            'summary' => 'Admin and system notifications in DynamoDB, real-time delivery and the push fallback.',
        ],
        'emails' => [
            'title' => 'Outgoing emails',
            'summary' => 'Every email the application sends: what triggers it, who receives it and which queue it goes through.',
        ],
        'payment' => [
            'title' => 'Payments (Stripe)',
            'summary' => 'One-time payments and subscriptions: flow, plan changes, cancellation, webhooks, testing, go-live tasks.',
        ],
        'invoicing' => [
            'title' => 'Invoicing (Billingo)',
            'summary' => 'The provider-independent invoicing architecture, idempotency, the PDF archive and the daily reconciliation.',
        ],
        'refund-policy' => [
            'title' => 'Refund rules',
            'summary' => 'Separating goodwill from statutory refunds, the policies, the wiring and the known limitations.',
        ],
        'account-deletion' => [
            'title' => 'Account deletion and abuse prevention',
            'summary' => 'What happens to the subscription and the right of withdrawal on deletion, and how banned/deleted account emails are kept as hashes.',
        ],
        'ai-integrations' => [
            'title' => 'AI (Claude) integrations',
            'summary' => 'The auto-fix pipeline and the runtime Anthropic calls: how they work, configuration, troubleshooting, token budget.',
        ],
        'events' => [
            'title' => 'Events and their listeners',
            'summary' => 'Which events have listeners and which ones could still be subscribed to.',
        ],
        'monitoring' => [
            'title' => 'Monitoring product',
            'summary' => 'How the monitoring product is built: checks, queue and worker, infrastructure plan, fixed outbound IPs, self-monitoring, load test, environment variables.',
        ],
        'fcm-social-login' => [
            'title' => 'FCM and social login',
            'summary' => 'Obtaining the Firebase (web push), Google and Facebook login credentials, the local development domain.',
        ],
        'login-privacy-checklist' => [
            'title' => 'Login methods and data handling',
            'summary' => 'Open questions to discuss with a lawyer about the data handling of passwordless login methods.',
        ],
        'refund-aszf-checklist' => [
            'title' => 'Terms and checkout texts',
            'summary' => 'What the terms, the checkout and the emails must say because of the refund logic.',
        ],
        'refund-prelaunch-legal-checklist' => [
            'title' => 'Pre-launch legal review',
            'summary' => 'Questions to settle with a lawyer and an accountant before the refund layer goes live.',
        ],
        'admin-users' => [
            'title' => 'Users',
            'summary' => 'Finding a user, account actions (activate, password reminder, cache, impersonate, delete, role) and manual account creation.',
        ],
        'admin-error-reporter' => [
            'title' => 'Error reports',
            'summary' => 'The application\'s unique errors, subscribed users and closing errors with notification.',
        ],
        'admin-reports' => [
            'title' => 'User reports',
            'summary' => 'Reviewing reports (dismiss or suspend), handling appeals, and checking new accounts whose card or phone number matches a banned account, with AI support.',
        ],
        'admin-support-tickets' => [
            'title' => 'Support tickets',
            'summary' => 'User and guest bug reports: reading, AI translation to Hungarian, replying by e-mail and closing.',
        ],
        'admin-notifications' => [
            'title' => 'Send notification',
            'summary' => 'Sending an in-app notification to one user or everyone (live delivery, push, history).',
        ],
        'admin-refunds' => [
            'title' => 'Refunds',
            'summary' => 'Starting a manual (any amount) refund on an invoice, with a statutory amount suggestion; Stripe refund and credit note.',
        ],
        'admin-transactions' => [
            'title' => 'Transactions',
            'summary' => 'Payment log charts: successful/failed payments, revenue by currency, latest items.',
        ],
        'admin-reconciliation' => [
            'title' => 'Invoice reconciliation',
            'summary' => 'Live check that successful payments and invoices match (9 checks).',
        ],
        'admin-payout-reconciliation' => [
            'title' => 'Payout reconciliation',
            'summary' => 'Break a Stripe payout down into transactions and match them to local invoices.',
        ],
        'admin-aws-cost' => [
            'title' => 'AWS cost',
            'summary' => 'AWS cost of a month per service (Cost Explorer), next to the gross Stripe revenue of the same month.',
        ],
        'admin-compliance' => [
            'title' => 'Compliance (regions, countries, legal documents)',
            'summary' => 'Manage and publish regions, countries and legal documents (terms, privacy, marketing).',
        ],
        'admin-faq' => [
            'title' => 'FAQ',
            'summary' => 'Edit and publish the public FAQ and support-report content.',
        ],
        'admin-db-logs' => [
            'title' => 'Database logs',
            'summary' => 'Per-request SQL query log (non-production only).',
        ],
        'admin-cache-logs' => [
            'title' => 'Cache logs',
            'summary' => 'Per-request cache operations (HIT/MISSED/WRITE/FORGET), non-production only.',
        ],
        'admin-dynamodb-log' => [
            'title' => 'DynamoDB log',
            'summary' => 'Per-request DynamoDB operations log (local/staging).',
        ],
        'admin-request-log' => [
            'title' => 'Request log',
            'summary' => 'Combined view of a request\'s DB, cache and DynamoDB operations.',
        ],
        'admin-external-api-log' => [
            'title' => 'External API log',
            'summary' => 'Stripe and Billingo calls and Stripe webhooks log (7 days).',
        ],
        'admin-audit-logs' => [
            'title' => 'Audit log',
            'summary' => 'Who changed what and when: record history, login events, CSV export.',
        ],
        'admin-logged-events' => [
            'title' => 'Logged events',
            'summary' => 'Aggregated warning+ log entries (background errors, warnings).',
        ],
        'admin-daily-stats' => [
            'title' => 'Daily statistics',
            'summary' => 'Daily/period totals and trend of registrations, logins, matches and payments.',
        ],
        'admin-marketing' => [
            'title' => 'Marketing (signup sources)',
            'summary' => 'Signup sources per channel (utm) and how many are paying now.',
        ],
        'admin-ai-usage' => [
            'title' => 'AI token usage',
            'summary' => 'Monthly AI (Claude) token usage against the budget, per feature.',
        ],
        'admin-expirations' => [
            'title' => 'Expirations',
            'summary' => 'Expiry dates of certificates, domains, keys and contracts, with e-mail reminders.',
        ],
        'admin-aws-monitoring' => [
            'title' => 'AWS monitoring',
            'summary' => 'Live CloudWatch metrics, runbook and AI advisor for the production infrastructure.',
        ],
        'admin-dashboard' => [
            'title' => 'Dashboard',
            'summary' => 'To-dos, 14-day charts and group tiles on the Superadmin landing page.',
        ],
        'admin-guides' => [
            'title' => 'Guides',
            'summary' => 'Step-by-step guides for first launch, opening new countries and advertising.',
        ],
        'admin-test-social-login' => [
            'title' => 'Social login test',
            'summary' => 'Google/Facebook sign-in simulator for development and test environments.',
        ],
        'admin-test-stripe-payment' => [
            'title' => 'Stripe payment test',
            'summary' => 'Payment redirect and Stripe webhook simulator for development and test environments.',
        ],
        'admin-test-sms' => [
            'title' => 'SMS test',
            'summary' => 'Send a test SMS with the current SMS driver (log or AWS SNS) in development and test environments.',
        ],
        'admin-test-error-reporter' => [
            'title' => 'Error reporter test',
            'summary' => 'Trigger deliberate errors to try the error reporter package and the fix notification in development and test environments.',
        ],
        'admin-test-local-reset' => [
            'title' => 'Local reset',
            'summary' => 'Reset the local environment to a clean slate (wipe all data + seed the initial admin). Only with APP_ENV=local.',
        ],
    ],
];
