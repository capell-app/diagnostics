<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Enums;

enum DiagnosticsPermission: string
{
    case ViewDiagnosticsPage = 'View:DiagnosticsPage';
    case ExecuteDiagnosticsPage = 'Execute:DiagnosticsPage';
    case ViewPermissionAuditPage = 'View:PermissionAuditPage';
    case ViewCommandPalettePage = 'View:CommandPalettePage';
    case ExecuteCommandPalettePage = 'Execute:CommandPalettePage';
    case ViewSystemHealthPage = 'View:SystemHealthPage';
    case ViewSpeedAndErrorsPage = 'View:SpeedAndErrorsPage';
    case ViewQueueHealthPage = 'View:QueueHealthPage';
    case ExecuteQueueHealthPage = 'Execute:QueueHealthPage';
    case DeleteQueueHealthPage = 'Delete:QueueHealthPage';

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(
            fn (self $permission): string => $permission->value,
            self::cases(),
        );
    }
}
