<?php

declare(strict_types=1);

return [
    'command_palette' => [
        'retention_days' => 30,
    ],
    'expensive_scan_cache_ttl_seconds' => 300,

    'health_checks' => [
        'installed_json_path' => null,
        'local_packages_path' => null,
    ],

    'infrastructure' => [
        'warning_cache_drivers' => ['array', 'null'],
        'warning_queue_drivers' => ['sync', 'null'],
        'warning_mail_transports' => ['array', 'log'],
    ],

    // A sample of the visits to public pages, for "Speed and errors". Nothing about the visitor is kept.
    'page_visits' => [
        'enabled' => true,
        // One visit in this many is kept. Errors and slow visits are always kept.
        'sample_rate' => 10,
        'slow_milliseconds' => 2000,
        // The most rows written in one minute, whatever happens.
        'per_minute' => 120,
        // And in one day. A busy day keeps fewer visits, and each stands for more.
        'per_day' => 5000,
        'retention_days' => 30,
    ],

    'queue_monitor' => [
        'retention_days' => 14,
        'queues' => [
            'default',
        ],
        'queue_config_paths' => [
            'capell-email-studio.queue',
            'capell-newsletter.sync.queue',
            'capell-public-actions.queue',
            'migration-assistant.queue.name',
        ],
        'pending_jobs_enabled' => true,
        'retry_enabled' => true,
        'delete_pending_enabled' => true,
        'prune_enabled' => true,
        'trend_days' => 7,
        'stale_pending_seconds' => 300,
        'worker_heartbeat' => [
            'enabled' => false,
            'cache_prefix' => 'launch-health:queue-worker:',
            'maximum_age_seconds' => 300,
        ],
    ],
];
