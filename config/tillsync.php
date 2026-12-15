<?php

return [
    'trial_days' => (int) env('TILLSYNC_TRIAL_DAYS', 14),
    'admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('TILLSYNC_ADMIN_EMAILS', '')),
    ))),
];
