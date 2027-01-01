<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Lorisleiva\Actions\Action;

final class PruneQueueMonitorsAction extends Action
{
    public function handle(?int $retentionDays = null): int
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::DeleteQueueHealthPage->value);

        return ClearOldQueueMonitorsAction::run($retentionDays);
    }
}
