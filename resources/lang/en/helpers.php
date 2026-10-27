<?php

declare(strict_types=1);

return [
    'QueueHealthTable' => [
        'from' => 'Include jobs from this date, using the start, failure or creation date for the selected tab.',
        'until' => 'Include jobs up to and including this date, using the date for the selected tab.',
        'name' => 'Enter part of a job name; failed and pending jobs are matched against their stored payload.',
    ],
];
