<?php

return [

    // Bejelentkezett kezdőoldal (/home): első lépések, amíg a usernek nincs monitorja.
    'home_page' => [
        'greeting' => 'Hello, :name!',
        'lead' => 'Let\'s start with your first monitored website: a few clicks, and we will tell you when it goes down.',
        'first_title' => 'Add your first website',
        'first_text' => 'Enter its address and the first check runs right away. Alerts go to your account e-mail address.',
        'first_cta' => 'Create your first monitor',
        'next_title' => 'Next steps',
        'done' => 'Done',
        'step_channel_title' => 'More alert channels',
        'step_channel_text' => 'Telegram, Slack, Discord, a webhook or a colleague\'s e-mail address, so alerts do not go unnoticed.',
        'step_channel_cta' => 'Channels',
        'step_status_title' => 'Public status page',
        'step_status_text' => 'A page for your clients where they can see whether your service is up.',
        'step_status_cta' => 'Status pages',
        'step_billing_title' => 'Billing details',
        'step_billing_text' => 'As an individual or a company (with a tax number): these appear on your invoices.',
        'step_billing_cta' => 'Billing details',
        'tile_profile' => 'Your name and profile picture.',
        'tile_account' => 'Account settings, data export, account deletion.',
        'tile_subscription' => 'Your plan and payment.',
        'tile_support' => 'Report a problem and get help.',
    ],

    // Nyitóoldal: a lorem ipsum helyőrzők, a valódi bemutatkozó szöveg váltja őket.
    'welcome' => [
        'title' => 'Be the first to know when your website goes down',
        'lead' => 'Monitor websites and APIs in one place: availability, SSL and domain expiry, SEO, accessibility and broken links, with instant alerts and a public status page for your customers.',
        'about_title' => 'More than an uptime monitor',
        'about_text_1' => 'We do not just check that your site responds. We run regular audits for SEO, accessibility, security headers and broken links, and sum it up in a 0-100 health score that shows where your site stands.',
        'about_text_2' => 'Built for agencies too: one dashboard shows all your clients\' websites (how many are healthy, how many have warnings), and a public status page lets you inform your customers before they ask.',
        'feature_1_title' => 'Instant alerts',
        'feature_1_text' => 'Email, Telegram, Slack, Discord or webhook: we alert you after two failed checks in a row, and tell you when it is back up.',
        'feature_2_title' => 'Expiries in time',
        'feature_2_text' => 'We warn you 30, 14, 7 and 1 days before your SSL certificate or domain expires, so an expired certificate never surprises you.',
        'feature_3_title' => 'A status page for customers',
        'feature_3_text' => 'A public (or password-protected) page with 90-day uptime bars and incident times, without internal details.',
        'cta_title' => 'Try it for free: two monitors, right after you sign up.',
        'cta_home' => 'Go to the home page',
    ],

];
