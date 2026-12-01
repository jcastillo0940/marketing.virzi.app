<?php

return [
    'mjml_node_binary' => env('MJML_NODE_BINARY', 'node'),
    'live_send_enabled' => (bool) env('EMAIL_LIVE_SEND_ENABLED', false),
    'frequency_daily_limit' => (int) env('NEWSLETTER_FREQUENCY_DAILY_LIMIT', 1),
    'frequency_weekly_limit' => (int) env('NEWSLETTER_FREQUENCY_WEEKLY_LIMIT', 3),
    'quota' => [
        'prefix' => env('NEWSLETTER_QUOTA_PREFIX', 'sc-marketing:delivery-quota:v1'),
        'per_second' => (int) env('NEWSLETTER_QUOTA_PER_SECOND', 1),
        'per_minute' => (int) env('NEWSLETTER_QUOTA_PER_MINUTE', 60),
        'per_day' => (int) env('NEWSLETTER_QUOTA_PER_DAY', 100),
        'per_domain_second' => (int) env('NEWSLETTER_DOMAIN_QUOTA_PER_SECOND', 1),
        'per_domain_minute' => (int) env('NEWSLETTER_DOMAIN_QUOTA_PER_MINUTE', 20),
        'per_domain_day' => (int) env('NEWSLETTER_DOMAIN_QUOTA_PER_DAY', 50),
        'max_concurrent' => (int) env('NEWSLETTER_QUOTA_MAX_CONCURRENT', 1),
        'lease_seconds' => (int) env('NEWSLETTER_QUOTA_LEASE_SECONDS', 120),
        'redis_in_testing' => false,
    ],
];
