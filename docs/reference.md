# Diagnostics reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/diagnostics`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Diagnostics is an **Available** Capell package in the **Capell Operations** product group. It ships as `capell-app/diagnostics` and extends these surfaces: admin, console.

- Status: Available
- Tier: free
- Bundle: operations
- Composer package: `capell-app/diagnostics`
- Namespace: `Capell\Diagnostics`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\Diagnostics\Providers\MigrationMetadataServiceProvider`
- `Capell\Diagnostics\Providers\DiagnosticsServiceProvider`
- `Capell\Diagnostics\Providers\AdminServiceProvider`

### Config files

- `packages/diagnostics/config/capell-diagnostics.php`

### Migrations

- `packages/diagnostics/database/migrations/2026_05_10_190846_01_create_command_palette_runs_table.php`
- `packages/diagnostics/database/migrations/2026_05_29_000001_create_queue_monitors_table.php`
- `packages/diagnostics/database/migrations/2026_06_07_000001_create_diagnostics_health_snapshots_table.php`
- `packages/diagnostics/database/migrations/2026_07_10_000001_encrypt_command_palette_parameters.php`
- `packages/diagnostics/database/migrations/2026_09_29_120000_remove_implicit_timestamp_updates_from_diagnostics.php`

### Models

- `CommandPaletteRun`
- `DiagnosticsHealthSnapshot`
- `FailedJob`
- `PendingQueueJob`
- `QueueMonitor`

### Filament classes

- `CommandPalettePage`
- `DiagnosticsPage`
- `PermissionAuditPage`
- `QueueHealthPage`
- `SystemHealthPage`
- `PermissionAuditTable`
- `QueueHealthTable`
- `AlertsFilamentWidget`
- `CacheHealthFilamentWidget`
- `ConfigDriftFilamentWidget`
- `ContentGraphHealthFilamentWidget`
- `ContentHealthFilamentWidget`
- `MigrationsHealthFilamentWidget`
- `PackagesInstalledFilamentWidget`
- `RegistryHealthFilamentWidget`
- `SetupHealthFilamentWidget`
- `SiteHealthFilamentWidget`
- `TailwindBuildStatusFilamentWidget`
- `QueueOperationsStatsFilamentWidget`

### Extension contracts

- `CommandPaletteProvider`

### Actions

- `DiscoverCommandPaletteCommandsAction`
- `ExecuteCommandPaletteCommandAction`
- `PruneCommandPaletteRunsAction`
- `RedactCommandPaletteOutputAction`
- `ValidateCommandPaletteParametersAction`
- `BuildCacheHealthAction`
- `BuildConfigDriftAction`
- `BuildContentGraphHealthAction`
- `BuildMigrationsHealthAction`
- `BuildPackagesInstalledAction`
- `BuildRegistryHealthAction`
- `BuildSetupHealthAction`
- `BuildSiteHealthSummaryAction`
- `BuildTailwindBuildStatusAction`
- `BuildInfrastructureStatusAction`
- `BuildPermissionAuditQueryAction`
- `BuildPublicOutputSafetyReportAction`
- `BuildQueueHealthQueryAction`
- `BuildQueueOperationsStatsAction`
- `DeletePendingQueueJobAction`
- `DiscoverQueueMonitorQueuesAction`
- `FormatQueueJobNameAction`
- `PruneQueueMonitorsAction`
- `RetryFailedJobAction`
- `RetrySelectedFailedJobsAction`
- `SummarizeFailedJobExceptionAction`
- `DiscoverInstalledExtensionManifestsAction`
- `EnsureDiagnosticsPermissionsAction`
- `BuildExtensionHealthTrendAction`
- `ExportExtensionHealthReportCsvAction`
- `RecordExtensionHealthReportAction`
- `RunExtensionHealthChecksAction`
- `InspectPackageOwnershipAction`

### Data objects

- `CommandPaletteCommandData`
- `CommandPaletteParameterData`
- `CommandPaletteResultData`
- `CacheHealthData`
- `ConfigDriftData`
- `ConfigDriftEntryData`
- `ContentGraphHealthData`
- `ContentHealthData`
- `ContentHealthIssueData`
- `MigrationsHealthData`
- `PackageInfoData`
- `PackagesInstalledData`
- `RegistryEntryData`
- `RegistryHealthData`
- `RegistrySectionData`
- `SetupCheckData`
- `SetupHealthData`
- `SiteHealthOutcomeData`
- `SiteHealthSummaryData`
- `TailwindBuildStatusData`
- `TailwindSiteStatusData`
- `ExtensionHealthReportData`
- `ExtensionHealthTrendData`
- `HealthCheckResultData`
- `InfrastructureStatusData`
- `InstalledExtensionManifestData`
- `PackageOwnershipCandidateData`
- `PackageOwnershipInspectionData`
- `QueueOperationsStatsData`
- `QueuePendingStatsData`

### Jobs

- `RunCommandPaletteArtisanJob`

### Command signatures

- `capell:diagnostics:health`
- `capell:diagnostics:prune`

### Manifest action API

- `buildCacheHealth: Capell\Diagnostics\Actions\Dashboard\BuildCacheHealthAction`
- `buildConfigDrift: Capell\Diagnostics\Actions\Dashboard\BuildConfigDriftAction`
- `buildExtensionHealthTrend: Capell\Diagnostics\Actions\Health\BuildExtensionHealthTrendAction`
- `buildInfrastructureStatus: Capell\Diagnostics\Actions\DashboardReports\BuildInfrastructureStatusAction`
- `buildMigrationsHealth: Capell\Diagnostics\Actions\Dashboard\BuildMigrationsHealthAction`
- `buildPackagesInstalled: Capell\Diagnostics\Actions\Dashboard\BuildPackagesInstalledAction`
- `buildPermissionAuditQuery: Capell\Diagnostics\Actions\DashboardReports\BuildPermissionAuditQueryAction`
- `buildPublicOutputSafetyReport: Capell\Diagnostics\Actions\DashboardReports\BuildPublicOutputSafetyReportAction`
- `buildQueueHealthQuery: Capell\Diagnostics\Actions\DashboardReports\BuildQueueHealthQueryAction`
- `buildQueueOperationsStats: Capell\Diagnostics\Actions\DashboardReports\BuildQueueOperationsStatsAction`
- `buildRegistryHealth: Capell\Diagnostics\Actions\Dashboard\BuildRegistryHealthAction`
- `buildSetupHealth: Capell\Diagnostics\Actions\Dashboard\BuildSetupHealthAction`
- `buildTailwindBuildStatus: Capell\Diagnostics\Actions\Dashboard\BuildTailwindBuildStatusAction`
- `discoverInstalledExtensionManifests: Capell\Diagnostics\Actions\DiscoverInstalledExtensionManifestsAction`
- `ensureDiagnosticsPermissions: Capell\Diagnostics\Actions\EnsureDiagnosticsPermissionsAction`
- `inspectPackageOwnership: Capell\Diagnostics\Actions\InspectPackageOwnershipAction`
- `pruneCommandPaletteRuns: Capell\Diagnostics\Actions\CommandPalette\PruneCommandPaletteRunsAction`
- `recordExtensionHealthReport: Capell\Diagnostics\Actions\Health\RecordExtensionHealthReportAction`
- `runExtensionHealthChecks: Capell\Diagnostics\Actions\Health\RunExtensionHealthChecksAction`

### Scheduled commands

- `capell:diagnostics:prune (daily; manifest declared)`

### Console command classes

- `PruneDiagnosticsHistoryCommand`
- `RunDiagnosticsHealthCommand`

### Manifest contributions

- `admin-page: Capell\Diagnostics\Manifest\CommandPalettePageContribution`
- `admin-page: Capell\Diagnostics\Manifest\DiagnosticsPageContribution`
- `admin-page: Capell\Diagnostics\Manifest\PermissionAuditPageContribution`
- `admin-page: Capell\Diagnostics\Manifest\QueueHealthPageContribution`
- `admin-page: Capell\Diagnostics\Manifest\SystemHealthPageContribution`
- `dashboard-widget: Capell\Diagnostics\Manifest\SiteHealthWidgetContribution`
- `dashboard-widget: Capell\Diagnostics\Manifest\SystemHealthWidgetsContribution`
- `migration: Capell\Diagnostics\Manifest\DiagnosticsMigrationsContribution`
- `scheduled-job: Capell\Diagnostics\Manifest\DiagnosticsRetentionScheduleContribution`

### Health checks

- `Capell\Diagnostics\Health\DiagnosticsHealthCheck`

### Blade views

- `packages/diagnostics/resources/views/filament/pages/command-palette.blade.php`
- `packages/diagnostics/resources/views/filament/pages/diagnostics.blade.php`
- `packages/diagnostics/resources/views/widgets/cache-health.blade.php`
- `packages/diagnostics/resources/views/widgets/config-drift.blade.php`
- `packages/diagnostics/resources/views/widgets/content-graph-health.blade.php`
- `packages/diagnostics/resources/views/widgets/content-health.blade.php`
- `packages/diagnostics/resources/views/widgets/migrations-health.blade.php`
- `packages/diagnostics/resources/views/widgets/packages-installed.blade.php`
- `packages/diagnostics/resources/views/widgets/registry-health.blade.php`
- `packages/diagnostics/resources/views/widgets/setup-health.blade.php`
- `packages/diagnostics/resources/views/widgets/site-health.blade.php`
- `packages/diagnostics/resources/views/widgets/tailwind-build-status.blade.php`

### Cache tags

- `diagnostics`


## Data Model

- Required tables: `command_palette_runs`, `queue_monitors`, `diagnostics_health_snapshots`.
- Models: `CommandPaletteRun`, `DiagnosticsHealthSnapshot`, `FailedJob`, `PendingQueueJob`, `QueueMonitor`.
- Core record references in migrations: `users via user_id`.
- Migration files: `2026_05_10_190846_01_create_command_palette_runs_table.php`, `2026_05_29_000001_create_queue_monitors_table.php`, `2026_06_07_000001_create_diagnostics_health_snapshots_table.php`, `2026_07_10_000001_encrypt_command_palette_parameters.php`, `2026_09_29_120000_remove_implicit_timestamp_updates_from_diagnostics.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare null-on-delete relationships; retention is scheduled through `capell:diagnostics:prune` (daily; declared in the manifest).

<!-- prettier-ignore-end -->
