<?php

return [
    'month_title' => 'Select a month',
    'month_label' => 'Month',
    'show' => 'Show',
    'not_available' => 'No data available.',

    'cost_title' => 'AWS cost',
    'estimated' => 'Estimated',
    'estimated_hint' => 'The month is not over yet (or AWS has not finalised it), so the final total may change - refresh it later.',
    'fetched_at' => 'Fetched: :time (:ago)',
    'paid_note' => 'The AWS query is billed (about 0.01 USD per call), so it only runs when you press the button - opening the page does not call AWS. The result is stored, so viewing it again is free.',
    'fetch_button' => 'Fetch cost (about 0.01 USD)',
    'refresh_button' => 'Refresh (about 0.01 USD)',
    'confirm' => 'This is a billed AWS Cost Explorer call (about 0.01 USD). Continue?',
    'fetched' => 'The AWS cost has been fetched and stored (:month).',
    'not_fetched' => 'There is no fetched cost data for this month yet.',
    'service' => 'Service',
    'amount' => 'Amount',
    'share' => 'Share',
    'no_services' => 'There is no cost data for this month (AWS data lags by about 24 hours).',
    'hidden_services' => ':count more negligible items are not listed (they are included in the total).',

    'revenue_title' => 'Gross Stripe revenue',
    'revenue_payments' => ':count successful payments',
    'revenue_none' => 'There are no successful payments in the daily stats archive for this month.',
    'revenue_note' => 'Gross amount: the sum of successful transactions before Stripe fees and refunds, per currency and without conversion (AWS bills in USD). It comes from the daily stats archive (stats:collect-daily), supplemented live for today.',
    'revenue_transactions_link' => 'Open transactions',

    'setup' => [
        'title' => 'Setup',
        'disabled' => 'The AWS cost query is not switched on in this environment, so there is no cost data. The revenue side works regardless.',
        'error' => 'Fetching the AWS cost failed: :error',
        'steps_intro' => 'To switch it on, first activate Cost Explorer in the AWS Billing console (data appears after about 24 hours), then set the following in the environment .env (or in the ECS task definition environment variables):',
        'iam_intro' => 'The key (or the ECS task role) needs this read-only IAM policy - the Cost Explorer API does not support resource-level restrictions, hence the Resource "*":',
        'credentials_note' => 'In production do not set AWS_COST_EXPLORER_KEY: the ECS task role permissions apply instead, which is safer. Locally use a dedicated IAM user that can only do this.',
        'docs_link' => 'Detailed guide',
    ],
];
