<?php

return [
    'trial_days' => (int) env('TILLSYNC_TRIAL_DAYS', 14),
    'bootstrap_admin_email' => env('TILLSYNC_BOOTSTRAP_ADMIN_EMAIL'),
    'bootstrap_admin_password' => env('TILLSYNC_BOOTSTRAP_ADMIN_PASSWORD'),
    'bootstrap_admin_name' => env('TILLSYNC_BOOTSTRAP_ADMIN_NAME', 'TillSync Platform Administrator'),
    'trusted_proxies' => array_values(array_filter(array_map(
        static fn (string $proxy): string => trim($proxy),
        explode(',', (string) env('TRUSTED_PROXIES', '')),
    ))),
    'admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('TILLSYNC_ADMIN_EMAILS', '')),
    ))),
];
