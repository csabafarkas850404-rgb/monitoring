<?php

return [

    'title' => 'Profile',
    'page_description' => 'Your basic details (name, account type, company, use case, time zone) and your profile picture.',
    'nav_label' => 'My profile',

    'avatar_title' => 'Profile picture',
    'avatar_dropzone_hint' => 'Drag an image here, or click to browse',
    'avatar_zoom_label' => 'Zoom',
    'avatar_save_button' => 'Save',
    'avatar_cancel_button' => 'Cancel',
    'avatar_upload_error' => 'Could not upload the image. Please try again.',
    'avatar_throttled' => 'Too many attempts. Try again in :time.',
    'avatar_saved' => 'Saved',
    'avatar_remove_button' => 'Remove profile picture',
    'avatar_remove_confirm' => 'Are you sure you want to remove your profile picture? The first letter of your name will be shown instead.',
    'avatar_removed' => 'Your profile picture has been removed.',

    'name_label' => 'Name',
    'account_type_label' => 'Account type',
    'account_type_individual' => 'Individual',
    'account_type_company' => 'Company',
    'company_name_label' => 'Company name',
    'website_label' => 'Website',
    'website_company_label' => 'Company website',
    'website_hint' => 'Full address, e.g. https://example.com',
    'company_size_label' => 'Company size',
    'job_title_label' => 'Job title',
    'use_case_label' => 'Use case',
    'timezone_label' => 'Time zone',
    'timezone_hint' => 'Times (outages, notifications, checks) are shown in this time zone. The system default (:default) is preselected. The month boundaries of the monthly report follow the system time zone.',
    'not_specified' => '– Not specified –',

    'company_size' => [
        '1' => 'Just me',
        '2_10' => '2–10 people',
        '11_50' => '11–50 people',
        '51_200' => '51–200 people',
        '201_plus' => 'Over 200 people',
    ],

    'use_case' => [
        'own_websites' => 'My own websites',
        'client_websites' => 'Client websites',
        'saas_product' => 'SaaS product',
        'ecommerce' => 'Online store',
        'other' => 'Other',
    ],

    'save_button' => 'Save',
    'profile_updated' => 'Your profile was updated.',
    'monthly_report_label' => 'Send me the monthly report by e-mail',
    'monthly_report_hint' => 'The monthly report summary for the agency plans (Premium, Platinum), sent on the 1st of each month. When off, the report stays available on the site.',
];
