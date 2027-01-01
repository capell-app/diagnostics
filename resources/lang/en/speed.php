<?php

declare(strict_types=1);

return [
    'title' => 'Speed and errors',
    'widget_heading' => 'How fast is your site?',
    'widget_link' => 'See speed and errors',

    'most_wait' => 'Most visitors wait :time or less.',
    'too_few' => 'Too few visits to say how fast your site is.',
    'too_few_detail' => 'Capell records 1 visit in :rate. The figures appear once there are enough.',
    'slow_pages_week' => '{0} No page was slow this week.|{1} 1 page was slow more than once this week.|[2,*] :count pages were slow more than once this week.',
    'slow_pages_month' => '{0} No page was slow in the last 30 days.|{1} 1 page was slow more than once in the last 30 days.|[2,*] :count pages were slow more than once in the last 30 days.',
    'not_seen' => 'Stored pages that your web server sends without PHP cannot be seen here.',

    'trend_label' => 'How long most visitors waited, day by day',
    'day_without_figure' => 'too few visits',
    'seconds' => '{1} :seconds second|[2,*] :seconds seconds',
    'day_format' => 'MMM D',
    'seconds_short' => ':seconds s',

    'period' => 'Period',
    'last_days' => 'Last :days days',
    'site' => 'Site',
    'all_sites' => 'All sites',

    'slow_heading' => 'Slowest pages',
    'slow_description' => 'Visitors waited :time or more for these pages, more than once.',
    'slow_none' => 'No page was slow more than once.',
    'slow_times' => '{1} slow once|[2,*] slow :count times',
    'usually' => 'usually :time',
    'longest' => 'longest :time',

    'failed_heading' => 'Pages with errors',
    'failed_description' => 'Visitors saw an error instead of these pages. Your developer finds the cause in the error log.',
    'failed_none' => 'No page failed.',
    'failed_times' => '{1} failed once|[2,*] failed :count times',

    'missing_heading' => 'Missing addresses',
    'missing_description' => 'People open these addresses and find no page. Forward them to a page that fits.',
    'missing_none' => 'No missing address was opened often.',
    'missing_times' => '{1} opened :about once|[2,*] opened :about :count times',
    'about' => 'about',

    'last_seen' => 'last on :day',

    'open' => 'Open page',
    'forward' => 'Forward',
    'prepare' => 'Prepare now',
    'prepare_help' => 'Stores the finished page, so the next visitor gets it at once.',
    'prepare_started' => 'The page is being prepared',
    'prepare_started_body' => 'This runs in the background and takes a moment.',
    'prepare_failed' => 'The page could not be prepared',
    'prepare_failed_body' => 'Visitors still get it. Your developer can check the background jobs.',
    'prepare_not_possible' => 'This page cannot be stored',
    'prepare_not_possible_body' => 'Your settings leave this address out, so it is built for each visitor.',
];
