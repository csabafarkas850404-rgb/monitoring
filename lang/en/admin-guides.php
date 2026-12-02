<?php

// The admin "Guides" pages (App\Http\Controllers\Admin\AdminGuideController)
// - the 'guides' keys are the route parameters (admin/guides/{guide}). Per
// section: 'items' (steps/points, in order), optional 'code' (copyable
// snippet) and 'note' (highlighted warning).

return [
    'guides' => [
        'first-steps' => [
            'title' => 'First steps after deployment',
            'icon' => 'bi-rocket-takeoff',
            'summary' => 'What the admin has to set up after the first production deployment, before users can register.',
            'intro' => 'On the first production deployment the system automatically creates the initial Superadmin account (config/auth.php initial_admin). Do the steps below in this order before letting real traffic onto the system.',
            'sections' => [
                [
                    'title' => '1. Signing in and securing the account',
                    'items' => [
                        'Sign in with the initial admin email: with the "Sign in with Google" button (the email is already stored as verified), or set a password via the "Forgot password" link. If the INITIAL_ADMIN_PASSWORD env was set, you can use that as well.',
                        'If MFA is enabled, the system asks for the second factor after signing in. Set up Google Authenticator (Account → Two-step verification); the email code is a good fallback.',
                        'Fill in your profile (at least the gender), otherwise the system redirects every page to the profile page.',
                        'If you used INITIAL_ADMIN_PASSWORD, change the password after signing in and remove it from the env.',
                    ],
                ],
                [
                    'title' => '2. Legal regions and countries',
                    'items' => [
                        'Admin → Legal compliance → Regions: add at least one region (e.g. name: "European Union", code: EU). The region decides which Terms version applies to the user.',
                        'Admin → Legal compliance → Countries: add the countries registration is allowed from (e.g. HU) and assign them to the region. The country code is the value of the X-Country-Code header sent by Cloudflare (ISO 3166-1 alpha-2).',
                        'After adding the country, the system asks once for your own default region too - select it.',
                    ],
                ],
                [
                    'title' => '3. Uploading and publishing legal documents',
                    'items' => [
                        'Admin → Legal compliance → Documents. The types: privacy policy (privacy_policy, one shared for all regions), Terms (terms, separate per region) and optionally marketing consent (marketing_consent).',
                        'Create a new version (draft) and fill in the title and content per country in the text editor.',
                        'Press "Publish". The system then uploads the document per country to S3 (this needs a working AWS key/S3 bucket - if the upload fails, the document stays unpublished and you get an error message). From then on this is what has to be accepted at registration, and already registered users get an acceptance page (checkpoint) on their next page load.',
                        'The acceptance mode is set with the LEGAL_COMPLIANCE_ACCEPTANCE_MODE env: "checkboxes" (mandatory checkboxes) or "implicit" (notice text next to the button).',
                    ],
                    'note' => 'Have a lawyer review the texts before publishing. Any change needs a new version, which every user has to accept again - so only publish final texts.',
                ],
                [
                    'title' => '4. Content and support',
                    'items' => [
                        'Admin → Edit FAQ: add the frequently asked questions per category; they appear on the support page before the support chatbot.',
                        'Check that MAIL_ERROR_ADDRESSES is set: error alerts, the daily ops digest and the AI budget alert go there.',
                    ],
                ],
                [
                    'title' => '5. Checking payments and sign-in',
                    'items' => [
                        'Admin → Test → Stripe payment: run a test payment and check that the webhook processed it (Transactions, External API log).',
                        'Admin → Test → Social login: check Google and Facebook sign-in on the production domain (the redirect URLs at the providers must point to the production domain too).',
                        'Check the Invoice reconciliation page: are the Billingo invoices created for the payments.',
                    ],
                ],
                [
                    'title' => '6. Monitoring and further admins',
                    'items' => [
                        'Admin → AWS monitoring: set the AWS_MONITORING_* env variables and the read-only IAM permission (see the page\'s Setup card).',
                        'Admin → AI token usage: set the monthly budget (AI_MONTHLY_TOKEN_BUDGET).',
                        'Create further admins on the Admin → Users page by changing their role (Superadmin, user admin or billing admin). MFA applies to all of them.',
                    ],
                ],
                [
                    'title' => '7. Last steps before going live',
                    'items' => [
                        'If Basic Auth was set up for testing (TESTING_BASIC_AUTH_USER/PASSWORD secrets), remove it and deploy again.',
                        'Set up Cloudflare and the allowed countries (see the "Opening countries" guide).',
                        'Go through the checklist in /admin/docs/deploy-production.',
                    ],
                ],
            ],
        ],

        'countries' => [
            'title' => 'Opening countries (Cloudflare)',
            'icon' => 'bi-globe-europe-africa',
            'summary' => 'How to enable the system for more countries: Cloudflare country filtering, the country header, legal documents, prices and tax.',
            'intro' => 'The system knows the country from the X-Country-Code header that Cloudflare adds to every request (config/legal-compliance.php). It decides which legal document has to be accepted, which currency prices are shown in, and whether the visitor may enter at all. Opening a new country therefore has two parts: the Cloudflare setup and the application setup.',
            'sections' => [
                [
                    'title' => '1. Cloudflare basic setup (one-off)',
                    'items' => [
                        'Create a Cloudflare zone for the domain and delegate the domain\'s name servers to Cloudflare (at the registrar).',
                        'In DNS, the application\'s record must be "Proxied" (orange cloud). Only then does traffic go through Cloudflare, and only then is the country header added.',
                        'SSL/TLS mode: Full (strict).',
                        'The booker-infra repo contains prepared Terraform (cloudflare.tf, enable_cloudflare=false by default). Compare the ruleset schema with the current Cloudflare provider docs before applying it.',
                    ],
                ],
                [
                    'title' => '2. Setting the X-Country-Code header',
                    'items' => [
                        'Rules → Transform Rules → Modify Request Header → Create rule.',
                        'Condition: all incoming requests.',
                        'Action: Set dynamic, header name X-Country-Code, value the expression below.',
                        'Optionally, in the same rule, a second header: X-Region-Code = ip.src.subdivision_1_iso_code. With it the age of majority is checked per state in the USA and Canada (config/adult-age.php); without it the country\'s strictest age applies (USA: 21, Canada: 19).',
                    ],
                    'code' => 'ip.src.country',
                    'note' => 'Without the header the application treats every visitor as the test_country_code (HU) of config/legal-compliance.php. Before going live, check that the header really arrives (e.g. with a foreign VPN the /payment page shows another currency).',
                ],
                [
                    'title' => '3. Locking down the origin (mandatory security step)',
                    'items' => [
                        'The AWS load balancer\'s security group must accept HTTPS traffic ONLY from Cloudflare\'s IP ranges (https://www.cloudflare.com/ips/). Otherwise anyone can bypass Cloudflare and send a forged X-Country-Code header themselves, defeating the country filter and the legal document selection.',
                        'Optionally enable Authenticated Origin Pulls too (client certificate between Cloudflare and the origin).',
                    ],
                ],
                [
                    'title' => '4. Filtering allowed countries (WAF)',
                    'items' => [
                        'Security → WAF → Custom rules → Create rule, action: Block (or Managed Challenge, if borderline visitors may pass after a check).',
                        'The expression blocks the non-allowed countries but lets through the Stripe webhook (Stripe\'s servers call from the USA) and verified search engine bots (SEO).',
                        'When opening a new country, just add its code to the list (e.g. {"HU" "AT" "DE"}).',
                    ],
                    'code' => '(not ip.src.country in {"HU"} and not http.request.uri.path eq "/stripe/webhook" and not cf.client.bot)',
                    'note' => 'If you also administer from abroad, add your own IP as an exception (and not ip.src in {...}) or protect the /admin path with Cloudflare Access - otherwise you lock yourself out while travelling.',
                ],
                [
                    'title' => '5. Adding the country in the application',
                    'items' => [
                        'Admin → Legal compliance → Countries: add the country and assign it to the right region. For an EU country this is usually the existing EU region; outside the EU (e.g. USA) it is worth creating a new region with its own Terms.',
                        'Admin → Legal compliance → Documents: fill in the per-country text of the documents for the new country (in its language), and publish a new version if the existing one doesn\'t cover the country.',
                        'Prices: in config/pricing.php currency_by_country, map the country to a currency, and on the Stripe Dashboard add that currency to the Prices (Add another currency). Without it the Price\'s base currency is shown.',
                        'Tax: enable Stripe Tax and add the tax registrations (EU: OSS; USA: nexus per state; Australia: GST). Check with the accountant whether the Billingo invoice is appropriate for foreign buyers.',
                        'Language: the interface is currently available in hu, en, de, fr, es and ar. A new language needs a new translation in the lang/ directory.',
                    ],
                ],
                [
                    'title' => '6. Legal and business checks',
                    'items' => [
                        'The country\'s rules for dating services (age limit, data protection, consumer protection, right of withdrawal) - consult a lawyer.',
                        'Customer support: the FAQ and the support answers have to be prepared in the country\'s language too.',
                        'If the country will be served from another AWS region (e.g. US), that deployment has its own APP_REGION (config/region-guard.php); chat between regions works through the region-guard Redis connections.',
                        'The full checklist (business, legal, tax, code, infrastructure): Documentation → "New country in an existing region", or "Launching a new region" for a new region.',
                    ],
                ],
                [
                    'title' => '7. Testing',
                    'items' => [
                        'With a VPN from the given country, check: blocking/allowing works, the right currency is shown on /payment, and the right legal documents have to be accepted at registration.',
                        'The Cloudflare Security → Events page shows the blocked requests; if it blocks legitimate traffic, refine the rule.',
                    ],
                ],
            ],
        ],

        'advertising' => [
            'title' => 'Advertising (Google, Facebook)',
            'icon' => 'bi-megaphone',
            'summary' => 'How to advertise the application in Google Ads and on Meta (Facebook, Instagram), and what to watch out for with dating ads.',
            'intro' => 'Advertising dating services is a restricted category on both platforms: special rules apply, and Meta also requires prior permission. The rules change often, so always check the platform\'s current policies before launching a campaign.',
            'sections' => [
                [
                    'title' => '1. Preparation (for both platforms)',
                    'items' => [
                        'Landing page: the ad should lead to a fast, mobile-optimized page with a clear sign-up button. The Terms and the privacy policy must be reachable.',
                        'Conversion tracking: the system already sends GA4 events for registration ("sign_up") and successful payment ("purchase"); use these as conversions on the ad platforms.',
                        'Cookie consent: in the EEA, Google Consent Mode v2 and the Meta Pixel may only measure after the user\'s consent. The existing cookie banner does not send Consent Mode signals to Google yet - this has to be wired up before starting ads (a development task).',
                        'UTM parameters: put utm_source, utm_medium and utm_campaign on every ad link so campaigns can be separated in GA4.',
                        'Targeting: only target countries that are allowed in Cloudflare and have published legal documents.',
                    ],
                ],
                [
                    'title' => '2. Google Ads',
                    'items' => [
                        'Create a Google Ads account and complete Advertiser verification.',
                        'Link the GA4 property to the Google Ads account and import the "sign_up" and "purchase" events as conversions ("purchase" should be the primary one).',
                        'Rules: dating ads fall under the restricted "Dating and companionship" category. Targeting minors is forbidden, sexual content is not allowed, and some countries have further restrictions.',
                        'Campaign types: to start, a Search campaign on the brand name and intent keywords (e.g. "dating [city]"), plus a Performance Max or Demand Gen campaign with image/video creatives.',
                        'Budget: start small (e.g. the equivalent of 15-30 EUR per day per campaign). After a 2-3 week learning period, scale based on cost per registration and cost per payment (CPA).',
                        'If there will be a mobile app, App campaigns give a separate channel (optimized for installs).',
                    ],
                ],
                [
                    'title' => '3. Meta (Facebook, Instagram)',
                    'items' => [
                        'Create a Meta Business Portfolio and an ad account, and verify the domain (Business Settings → Brand Safety → Domains).',
                        'Dating ads on Meta need prior written permission (the "Dating" policy): apply with the form found in Meta\'s advertising policies. Without permission the ads are rejected and the account may be restricted.',
                        'Measurement: the Meta Pixel and the Conversions API are not built into the application yet. This needs development (together with consent handling); until then campaigns can only be optimized for clicks or measured via UTM in GA4.',
                        'Targeting: 18+, the allowed countries. Meta may restrict detailed targeting for dating ads; then broad targeting and good creatives are key.',
                        'Creatives: short vertical videos (Reels, Stories) and real images used with consent. No sexual hints, no "click and date tonight" style promises, and no images that look like fake profiles.',
                        'Campaign objective: Leads or Traffic to start; once measurement is in place, Sales/Conversions on registration or payment.',
                    ],
                ],
                [
                    'title' => '4. Measuring and optimizing',
                    'items' => [
                        'Track weekly: impression → click (CTR), click → registration, registration → payment, and the CPA per channel.',
                        'Test one thing at a time (creative, audience or landing page), otherwise you won\'t know what caused the change.',
                        'Also check the Daily statistics and Transactions admin pages: conversions measured by the ad platform and real payments may differ.',
                        'Before a bigger campaign, check the AWS monitoring page and its capacity steps so the system can take the traffic spike.',
                    ],
                ],
                [
                    'title' => '5. Legal aspects',
                    'items' => [
                        'Promises in the ad (e.g. free registration, prices) must match the Terms and the actual prices.',
                        'Only send marketing emails with marketing consent (the marketing_consent document).',
                        'Only use user photos and stories in ads with explicit written consent.',
                    ],
                ],
            ],
        ],
    ],
];
