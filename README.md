# Diagnostics

<!-- prettier-ignore-start -->

Whoever looks after your site gets a few admin pages for checking on its health. A System Health dashboard shows cards for setup and migrations, and for the cache and for settings files that have drifted from Capell's defaults.

The queue page lists failed background jobs, which are tasks that run behind the scenes, with the first line of each error. People with the right permission can retry them, though a retry only hands the job back and does not show the fault has gone. When jobs wait in the database, people with the remove permission can take one out of the queue. The Command Palette page runs four maintenance commands from the admin. One is a health check and three are for HTML Cache. Clearing the cache or processing stale pages asks for a confirmation tick first.

Diagnostics reports what is wrong when someone opens it. It sends no alerts and does not watch the site from outside. Commands that run in the background need the process that runs your jobs to be up.

Every command run from the palette is logged for 30 days, with who ran it and what it printed, and common secrets are hidden.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/diagnostics).
- **Licence:** Published under MIT in `composer.json`.
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.101`, `capell-app/core ^1.0.101`, `capell-app/html-cache ^1.0.69`, `croustibat/filament-jobs-monitor ^4.4`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`.
- **Install:** `composer require capell-app/diagnostics`.

## Quick Start

1. Install the package: `composer require capell-app/diagnostics`.
2. Open the package admin surface at `/admin/diagnostics` and confirm Diagnostics is available.

## For Developers

Each health signal and command operation is isolated in an Action or provider, including parameter validation and output redaction before a run is stored.

## Configure

- **Configuration files:** `config/capell-diagnostics.php`.
- **Commands:** `php artisan capell:diagnostics:health`, `php artisan capell:diagnostics:prune`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.101`, `capell-app/core ^1.0.101`, `capell-app/html-cache ^1.0.69`.
- Run migrations before opening package resources or public routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:diagnostics:prune (daily; package registered)`.
- Custom write integrations must preserve invalidation for `diagnostics` cache tags.

## Screens And Workflow

![Developer tools dashboard](docs/screenshots/diagnostics-dashboard.png)

![Site health widget on Dashboard tools](docs/screenshots/health-widgets-on-the-admin-dashboard.png)

- Developer tools dashboard (admin).
- Site health widget on Dashboard tools (admin).
- Command palette page (admin).
- System health page (admin).
- Permission audit page (admin).
- Background jobs page (admin).
- Command palette page with admin sidebar menu open (admin).
- Close-up of the site health list (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/html-cache`.
- Admin navigation: declares `admin-page: CommandPalettePageContribution`, `admin-page: DiagnosticsPageContribution`, `admin-page: PermissionAuditPageContribution`, `admin-page: QueueHealthPageContribution`, `admin-page: SpeedAndErrorsPageContribution`, `admin-page: SystemHealthPageContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `dashboard-widget: SiteHealthWidgetContribution`, `dashboard-widget: SiteSpeedWidgetContribution`, `dashboard-widget: SystemHealthWidgetsContribution`.
- Permissions: `View:DiagnosticsPage`, `Execute:DiagnosticsPage`, `View:PermissionAuditPage`, `View:CommandPalettePage`, `Execute:CommandPalettePage`, `View:SystemHealthPage`, `View:SpeedAndErrorsPage`, `View:QueueHealthPage`, `Execute:QueueHealthPage`, `Delete:QueueHealthPage`.
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/capell-diagnostics.php`.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `capell:diagnostics:prune (daily; package registered)`; queue jobs `RunCommandPaletteArtisanJob`.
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
