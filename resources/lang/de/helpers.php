<?php

declare(strict_types=1);

return [
    'QueueHealthTable' => [
        'from' => 'Jobs ab diesem Datum einbeziehen; je nach ausgewähltem Tab gilt das Start-, Fehlschlag- oder Erstellungsdatum.',
        'until' => 'Jobs bis einschließlich zu diesem Datum einbeziehen; es gilt das Datum des ausgewählten Tabs.',
        'name' => 'Geben Sie einen Teil eines Job-Namens ein; fehlgeschlagene und ausstehende Jobs werden anhand ihrer gespeicherten Payload abgeglichen.',
    ],
];
