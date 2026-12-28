# Changelog

All notable changes to `capell-app/diagnostics` will be documented in this file.

## Unreleased

- Cache health no longer shows a "Warm cache" button that could not be used, with its note to ask your developer. It shows the cached, stale and missing pages.
- Cache health counts only pages the cache can hold. The not-found and maintenance pages, which every site has, and pages that are not public no longer show as missing for good.
- Cache health keeps working after an extension with its own pages is uninstalled.
- System health says so when it has nothing to show you, because its checks are for other roles. The page was empty below its heading.
- A line that ends in a letter such as "х" or "à" keeps that letter in the answer of a command.
- Queued jobs no longer fail on a site where the package is downloaded and not installed. The jobs monitor it brings in wrote to a table that was not there. It now records jobs only while the extension is on.
- System health no longer reports every Core and Admin migration as orphaned. It looks for them where Composer installed the packages.
- Developer tools opens with its lists of makers and registry entries closed, and System health with its orphaned migrations closed. Each says how many it holds. Pending migrations stay open.
- Stopped loading the upstream jobs monitor stylesheet on every admin page. It is a Tailwind 3 build that reset `box-shadow` under the admin's Tailwind 4 theme and removed the borders of cards that use the `ring-1` utility.
- Restricted web command-palette discovery to an explicit command-and-parameter allow-list, excluding production guard bypasses and future unknown commands.
- Moved health scans and HTML cache mutation commands from synchronous admin requests to audited queue jobs.
- Queue operations stats now report oldest pending job age and liveness status so operators can spot stale queues.
- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.
- Package health reporting now reflects declared health-check classes and shows implemented/stub/broken counts instead of presenting raw manifest counts as health.
- Command palette output is redacted before it is returned or persisted to `command_palette_runs.output`.
- Command palette Artisan operations use an explicit allow-list; unknown `capell:*` commands are unavailable from the web surface.
- Added the `capell:diagnostics:health` doctor command to run extension health checks from the console with table or JSON output.
- `DiagnosticsHealthCheck` can run assertions by manifest key so the package's four declared health checks map to addressable checks.
- Infrastructure status warning drivers are now configurable so environments that intentionally use local-only cache, queue, or mail transports can avoid false warnings.

## 2026-06-03

### Added

- `RunExtensionHealthChecksAction` now resolves every health check declared in installed package manifests, classifies each as implemented, stub, or broken via reflection, and executes the runnable ones to capture real pass/fail outcomes with their declared severity. This replaces the previous behaviour where declared health checks were only counted, producing a false-green dashboard.
- `HealthCheckResultData`, `ExtensionHealthReportData`, and `HealthCheckImplementationStatus` describe the per-check and monorepo-wide health rollup.

### Changed

- `DiagnosticsHealthCheck` is now a real reference health check: it verifies package-catalog discovery, manifest metadata, system-health widget registration, and the failed-job summary instead of asserting nothing.
- Rewrote the marketplace summary, description, top-level description, and composer description to lead with the cross-package install-health value proposition; expanded composer keywords; and wired the six committed admin screenshots into `marketplace.screenshots`.
