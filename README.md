# Diagnostics

<!-- prettier-ignore-start -->

## What It Does

Diagnostics adds package, configuration, cache, content, permission, and queue health reporting plus a guarded command palette for trusted operations.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/extensions/diagnostics).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/extensions/diagnostics).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.71`, `capell-app/core ^1.0.75`, `capell-app/html-cache ^1.0`, `croustibat/filament-jobs-monitor ^4.4`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`.
- **Install:** `composer require capell-app/diagnostics`.

Operators inspect health widgets and focused report pages, investigate queue failures, and run permitted diagnostic commands with recorded parameters and output.

## Who It Is For

**For developers:** Each health signal and command operation is isolated in an Action or provider, including parameter validation and output redaction before a run is stored.

**For teams:** Teams get a shared view of operational problems and enough context to route content, configuration, permission, or queue issues to the right owner.

## Quick Start

1. Install the package: `composer require capell-app/diagnostics`.
2. Open the package admin surface at `/admin/diagnostics` and confirm Diagnostics is available.

## Configure

- **Configuration files:** `config/capell-diagnostics.php`.
- **Commands:** `php artisan capell:diagnostics:health`, `php artisan capell:diagnostics:prune`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.71`, `capell-app/core ^1.0.75`, `capell-app/html-cache ^1.0`.
- Run migrations before opening package resources or public routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:diagnostics:prune (daily; manifest declared)`.
- Custom write integrations must preserve invalidation for `diagnostics` cache tags.

## Screens And Workflow

![Developer tools dashboard](docs/screenshots/diagnostics-dashboard.png)

![Site health widget on Dashboard tools](docs/screenshots/health-widgets-on-the-admin-dashboard.png)

- Developer tools dashboard (admin).
- Site health widget on Dashboard tools (admin).
- Command palette page (admin).
- System health page (admin).
- Permission audit page (admin).
- Queue Operations page (admin).
- Command palette page with admin sidebar menu open (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/html-cache`.
- Admin navigation: declares `admin-page: CommandPalettePageContribution`, `admin-page: DiagnosticsPageContribution`, `admin-page: PermissionAuditPageContribution`, `admin-page: QueueHealthPageContribution`, `admin-page: SystemHealthPageContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `dashboard-widget: SiteHealthWidgetContribution`, `dashboard-widget: SystemHealthWidgetsContribution`.
- Permissions: `View:DiagnosticsPage`, `Execute:DiagnosticsPage`, `View:PermissionAuditPage`, `View:CommandPalettePage`, `Execute:CommandPalettePage`, `View:SystemHealthPage`, `View:QueueHealthPage`, `Execute:QueueHealthPage`, `Delete:QueueHealthPage`.
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/capell-diagnostics.php`.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `capell:diagnostics:prune (daily; manifest declared)`; queue jobs `RunCommandPaletteArtisanJob`.
- Cache tags: `diagnostics`.
- Commands: `capell:diagnostics:health`, `capell:diagnostics:prune`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package health check reports a problem | Package configuration or runtime dependencies are not ready | Run `php artisan capell:diagnostics:health` | Follow the reported checks, then rerun the doctor command |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-diagnostics.php`](config/capell-diagnostics.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [HTML Cache](../html-cache/README.md).

<!-- prettier-ignore-end -->
