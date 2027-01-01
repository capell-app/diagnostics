<?php

declare(strict_types=1);

return [
    'heading' => 'Vorschläge zur Verbesserung',
    'description' => 'Was am meisten hilft, soweit Capell es sieht. Capell ändert Ihren Server nie selbst.',
    'none' => 'Capell sieht an Ihrem Server nichts zu verbessern.',
    'how' => 'So geht es',
    'not_known' => 'nicht bekannt',
    'unknown' => 'Nicht bekannt: :items.',
    'unknown_disk' => 'freier Speicherplatz',
    'unknown_queue' => 'ob ein Queue-Worker läuft',
    'unknown_opcache' => 'ob OPcache an ist',

    'disk' => [
        'label' => 'Speicherplatz schaffen',
        'reason' => 'Nur :free sind frei.',
        'gain' => 'Uploads, Sicherungen und gespeicherte Seiten funktionieren weiter.',
        'steps' => [
            'Sehen Sie nach, was am meisten Platz braucht: `du -sh storage/*` im Ordner Ihrer Website.',
            'Löschen Sie alte Protokolle und Sicherungen, oder fragen Sie Ihren Anbieter nach mehr Platz.',
        ],
    ],
    'debug' => [
        'label' => 'Debug-Modus ausschalten',
        'reason' => 'Der Debug-Modus ist an. Fehlgeschlagene Besuche in den letzten 7 Tagen: :errors.',
        'gain' => 'Besucher sehen bei einem Fehler nichts mehr vom Innenleben Ihrer Website.',
        'steps' => [
            'Setzen Sie `APP_DEBUG=false` in der .env-Datei Ihrer Website.',
            'Führen Sie `php artisan config:cache` aus.',
        ],
    ],
    'queue' => [
        'label' => 'Queue-Worker starten',
        'reason' => 'Kein Queue-Worker kommt hinterher.:waiting',
        'waiting' => '{1} 1 Aufgabe wartet seit mehr als 15 Minuten.|[2,*] :count Aufgaben warten seit mehr als 15 Minuten.',
        'gain' => 'E-Mails, Bildgrößen und gespeicherte Seiten entstehen ohne Verzögerung.',
        'steps' => [
            'Führen Sie `php -d memory_limit=640M artisan queue:work --memory=512` auf Ihrem Server aus.',
            'Lassen Sie ihn mit Supervisor oder systemd laufen, oder schalten Sie ihn bei Ihrem Anbieter ein.',
            'Führen Sie nach jedem Update `php artisan queue:restart` aus.',
        ],
    ],
    'stored_pages' => [
        'label' => 'Gespeicherte Seiten einschalten',
        'reason' => 'Jede Seite entsteht für jeden Besucher neu. Übliche Dauer: :time.',
        'gain' => 'Capell behält die fertige Seite und sendet sie sofort.',
        'steps' => [
            'Setzen Sie `CAPELL_HTML_CACHE=true` in der .env-Datei Ihrer Website.',
            'Führen Sie `php artisan config:cache` aus.',
        ],
    ],
    'opcache' => [
        'label' => 'OPcache einschalten',
        'reason' => 'PHP liest seinen Code bei jedem Besuch neu. Übliche Dauer, bis eine Seite fertig ist: :time.',
        'gain' => 'PHP behält seinen Code im Speicher, so entsteht jede Seite schneller.',
        'steps' => [
            'Setzen Sie `opcache.enable=1` in der php.ini Ihrer Website, oder schalten Sie OPcache bei Ihrem Anbieter ein.',
            'Starten Sie PHP neu.',
        ],
    ],
    'first_builds' => [
        'label' => 'Seiten nach einem Update vorbereiten',
        'reason' => 'Etwa :builds Besuche warteten in 7 Tagen :time oder länger auf eine noch nicht gespeicherte Seite.',
        'gain' => 'Die Seiten sind fertig, bevor der erste Besucher kommt.',
        'steps' => [
            'Setzen Sie `CAPELL_HTML_CACHE_DEPLOY_WARM=true` in der .env-Datei Ihrer Website.',
            'Führen Sie `php artisan config:cache` aus.',
            'Prüfen Sie, ob ein Queue-Worker läuft. Er bereitet die Seiten im Hintergrund vor.',
        ],
    ],
    'cache' => [
        'label' => 'Cache zu Redis verlegen',
        'reason' => 'Ihre Website hat etwa :visits Besuche am Tag und legt ihren Cache in :place ab.',
        'place_file' => 'Dateien',
        'place_database' => 'der Datenbank',
        'gain' => 'Capell findet Gemerktes schneller, wenn viele gleichzeitig da sind.',
        'steps' => [
            'Installieren Sie Redis und die PHP-Erweiterung dazu, oder schalten Sie beides bei Ihrem Anbieter ein.',
            'Setzen Sie `CACHE_STORE=redis` in der .env-Datei Ihrer Website.',
            'Führen Sie `php artisan config:cache` aus.',
        ],
    ],
];
