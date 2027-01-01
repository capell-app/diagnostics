<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Enums;

/** What came of asking for a page to be prepared. Each names its message. */
enum PreparedPage: string
{
    case Started = 'started';
    /** The settings of HTML Cache leave this address out. */
    case NotPossible = 'not_possible';
    case Failed = 'failed';
}
