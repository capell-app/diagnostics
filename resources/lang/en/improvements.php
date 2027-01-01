<?php

declare(strict_types=1);

return [
    'heading' => 'Suggested improvements',
    'description' => 'What would help most, from what Capell can see. Capell never changes your server itself.',
    'none' => 'Capell sees nothing to improve on your server.',
    'how' => 'How to do it',
    'not_known' => 'not known',
    'unknown' => 'Not known: :items.',
    'unknown_disk' => 'free disk space',
    'unknown_queue' => 'whether a queue worker runs',
    'unknown_opcache' => 'whether OPcache is on',

    'disk' => [
        'label' => 'Make room on the disk',
        'reason' => 'Only :free are free.',
        'gain' => 'Uploads, backups and stored pages keep working.',
        'steps' => [
            'See what takes the most room: run `du -sh storage/*` in the folder of your site.',
            'Delete old logs and backups you no longer need, or ask your host for a larger disk.',
        ],
    ],
    'debug' => [
        'label' => 'Switch debug mode off',
        'reason' => 'Debug mode is on. Failed visits in the last 7 days: :errors.',
        'gain' => 'Visitors no longer see the inner workings of your site when a page fails.',
        'steps' => [
            'Set `APP_DEBUG=false` in the .env file of your site.',
            'Run `php artisan config:cache`.',
        ],
    ],
    'queue' => [
        'label' => 'Start the queue worker',
        'reason' => 'No queue worker is keeping up.:waiting',
        'waiting' => '{1} 1 job has waited for more than 15 minutes.|[2,*] :count jobs have waited for more than 15 minutes.',
        'gain' => 'Emails, photo sizes and stored pages are made without delay.',
        'steps' => [
            'Run `php -d memory_limit=640M artisan queue:work --memory=512` on your server.',
            'Keep it running with Supervisor or systemd, or switch it on in the panel of your host.',
            'Run `php artisan queue:restart` after every update.',
        ],
    ],
    'stored_pages' => [
        'label' => 'Switch stored pages on',
        'reason' => 'Every page is built anew for each visitor. Usual time for that: :time.',
        'gain' => 'Capell keeps the finished page and sends it at once.',
        'steps' => [
            'Set `CAPELL_HTML_CACHE=true` in the .env file of your site.',
            'Run `php artisan config:cache`.',
        ],
    ],
    'opcache' => [
        'label' => 'Switch OPcache on',
        'reason' => 'PHP reads its code anew on every visit. Usual time to build a page: :time.',
        'gain' => 'PHP keeps its code in memory, so every page is built faster.',
        'steps' => [
            'Set `opcache.enable=1` in the php.ini of your website, or switch OPcache on in the panel of your host.',
            'Restart PHP.',
        ],
    ],
    'first_builds' => [
        'label' => 'Prepare pages after an update',
        'reason' => 'About :builds visits in the last 7 days waited :time or more for a page that was not stored yet.',
        'gain' => 'Pages are ready before the first visitor comes.',
        'steps' => [
            'Set `CAPELL_HTML_CACHE_DEPLOY_WARM=true` in the .env file of your site.',
            'Run `php artisan config:cache`.',
            'Check that a queue worker runs. It prepares the pages in the background.',
        ],
    ],
    'cache' => [
        'label' => 'Move the cache to Redis',
        'reason' => 'Your site has about :visits visits a day and keeps its cache in :place.',
        'place_file' => 'files',
        'place_database' => 'the database',
        'gain' => 'Capell finds what it has kept faster when many people visit at once.',
        'steps' => [
            'Install Redis and its PHP extension, or switch both on in the panel of your host.',
            'Set `CACHE_STORE=redis` in the .env file of your site.',
            'Run `php artisan config:cache`.',
        ],
    ],
];
