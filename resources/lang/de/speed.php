<?php

declare(strict_types=1);

return [
    'title' => 'Tempo und Fehler',
    'widget_heading' => 'Wie schnell ist Ihre Website?',
    'widget_link' => 'Tempo und Fehler ansehen',

    'most_wait' => 'Die meisten Besucher warten höchstens :time.',
    'too_few' => 'Zu wenige Besuche, um das Tempo Ihrer Website zu nennen.',
    'too_few_detail' => 'Capell hält 1 von :rate Besuchen fest. Die Zahlen erscheinen, sobald es genug sind.',
    'slow_pages_week' => '{0} Diese Woche war keine Seite langsam.|{1} 1 Seite war diese Woche mehr als einmal langsam.|[2,*] :count Seiten waren diese Woche mehr als einmal langsam.',
    'slow_pages_month' => '{0} In den letzten 30 Tagen war keine Seite langsam.|{1} 1 Seite war in den letzten 30 Tagen mehr als einmal langsam.|[2,*] :count Seiten waren in den letzten 30 Tagen mehr als einmal langsam.',
    'not_seen' => 'Gespeicherte Seiten, die Ihr Webserver ohne PHP sendet, sind hier nicht zu sehen.',

    'trend_label' => 'Wie lange die meisten Besucher warteten, Tag für Tag',
    'day_without_figure' => 'zu wenige Besuche',
    'seconds' => '{1} :seconds Sekunde|[2,*] :seconds Sekunden',
    'day_format' => 'D. MMM',
    'seconds_short' => ':seconds s',

    'period' => 'Zeitraum',
    'last_days' => 'Letzte :days Tage',
    'site' => 'Website',
    'all_sites' => 'Alle Websites',

    'slow_heading' => 'Langsamste Seiten',
    'slow_description' => 'Auf diese Seiten warteten Besucher mehr als einmal :time oder länger.',
    'slow_none' => 'Keine Seite war mehr als einmal langsam.',
    'slow_times' => '{1} einmal langsam|[2,*] :count-mal langsam',
    'usually' => 'meist :time',
    'longest' => 'längstens :time',

    'failed_heading' => 'Seiten mit Fehlern',
    'failed_description' => 'Statt dieser Seiten sahen Besucher einen Fehler. Die Ursache steht im Fehlerprotokoll.',
    'failed_none' => 'Keine Seite ist ausgefallen.',
    'failed_times' => '{1} einmal ausgefallen|[2,*] :count-mal ausgefallen',

    'missing_heading' => 'Fehlende Adressen',
    'missing_description' => 'Diese Adressen werden geöffnet, aber es gibt keine Seite. Leiten Sie sie passend weiter.',
    'missing_none' => 'Keine fehlende Adresse wurde oft geöffnet.',
    'missing_times' => '{1} :about einmal geöffnet|[2,*] :about :count-mal geöffnet',
    'about' => 'etwa',

    'last_seen' => 'zuletzt am :day',

    'open' => 'Seite öffnen',
    'forward' => 'Weiterleiten',
    'prepare' => 'Jetzt vorbereiten',
    'prepare_help' => 'Speichert die fertige Seite, damit der nächste Besucher sie sofort bekommt.',
    'prepare_started' => 'Die Seite wird vorbereitet',
    'prepare_started_body' => 'Das läuft im Hintergrund und dauert einen Moment.',
    'prepare_failed' => 'Die Seite ließ sich nicht vorbereiten',
    'prepare_failed_body' => 'Besucher bekommen sie weiterhin. Ihr Entwickler kann die Hintergrundaufgaben prüfen.',
    'prepare_not_possible' => 'Diese Seite lässt sich nicht speichern',
    'prepare_not_possible_body' => 'Ihre Einstellungen lassen diese Adresse aus. Sie entsteht für jeden Besucher neu.',
];
