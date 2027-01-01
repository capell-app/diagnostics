# Diagnostics

<!-- prettier-ignore-start -->

Whoever looks after your site gets a few admin pages for checking on its health. A System Health dashboard shows cards for setup and migrations, and for the cache and for settings files that have drifted from Capell's defaults.

The queue page lists failed background jobs, which are tasks that run behind the scenes, with the first line of each error. People with the right permission can retry them, though a retry only hands the job back and does not show the fault has gone. When jobs wait in the database, people with the remove permission can take one out of the queue. The Command Palette page runs four maintenance commands from the admin. One is a health check and three are for HTML Cache. Clearing the cache or processing stale pages asks for a confirmation tick first.

Diagnostics reports what is wrong when someone opens it. It sends no alerts and does not watch the site from outside. Commands that run in the background need the process that runs your jobs to be up.

Every command run from the palette is logged for 30 days, with who ran it and what it printed, and common secrets are hidden.

## What it does

Diagnostics is Capell's operational cockpit. It combines extension and infrastructure health, package and registry inspection, permission counts, cache state, and queue activity. Some surfaces are read-only; the maker actions, command palette, queue retry, pending-job deletion, and history pruning perform real operations.

## Setup requirements

Run the package migrations so command runs, queue monitor history, and health snapshots can be recorded. Keep the normal queue worker running for monitored application jobs and background command-palette runs. Laravel's scheduler must also run for the declared daily Diagnostics retention task.

Queue history comes from the queue monitor integration. The **Waiting** tab is available only when the application's default queue uses the database driver and its jobs table exists. The **Failed** tab requires the configured failed-jobs table. Queue names and retention controls come from `capell-diagnostics` configuration; there is no Diagnostics settings screen.

## Where it appears

- The main dashboard can show a site-health summary.
- **System > Site health > System health** contains setup, alerts, content, registry, migration, package, configuration, cache, and frontend-build checks registered by the host and installed packages.
- **System > Site health > Speed and errors** shows how long visitors wait, the slowest pages, pages with errors and missing addresses. The dashboard panel **How fast is your site?** sums it up.
- **Reports > Diagnostics** shows maker safety, registered makers, configurators, components, and blocks. Running a maker may create files or records.
- **Reports > Command Palette** exposes only explicitly registered navigation and `capell:*` operations.
- **System > Site health > Background jobs** shows waiting jobs (where the queue uses the database driver), failed jobs and monitor history.
- **Reports > Permission Audit** shows each role with its user and permission counts; it does not edit roles.

## Permission boundaries

Viewing and changing operations are deliberately separate:

- `View:SystemHealthPage`, `View:DiagnosticsPage`, `View:CommandPalettePage`, `View:QueueHealthPage`, `View:SpeedAndErrorsPage`, and `View:PermissionAuditPage` open their respective surfaces.
- `Execute:DiagnosticsPage` exposes maker actions.
- `Execute:CommandPalettePage` is required to submit palette operations. The built-in Artisan palette commands use this one permission as their ability, with no separate per-command ability; a command from another provider can still declare its own `ability`, which is checked as well.
- `Execute:QueueHealthPage` retries individual, selected or all failed jobs, or every failed job of one kind.
- `Delete:QueueHealthPage` deletes pending database jobs and prunes queue-monitor history.

The configured super-administrator role bypasses these package permission checks. System and queue diagnostics are operationally global rather than site-scoped; cache-health site selection is restricted to the current account's accessible sites. Treat every view permission as access to infrastructure metadata, not simply a dashboard preference.

## What Speed and errors records

After the answer is sent, a sample of the visits to public pages is written to `diagnostics_page_visits`: the site, the day, the address without what follows a question mark, the result code, the time, whether a stored page was sent, and how many visits the row stands for. No visitor address, account, browser name, referring page or time of day is kept. Signed, preview and admin addresses, addresses that look as if they hold a token, an e-mail address or a customer number, and the usual addresses of scanners are left out.

`capell-diagnostics.page_visits` holds the settings: `enabled`, `sample_rate` (1 in 10), `slow_milliseconds` (2,000), `per_minute` (at most 120 rows, whatever happens), `per_day` (at most 5,000 rows) and `retention_days` (30, removed by the daily task, and in small portions while visits are recorded). In a minute or a day with many visits fewer rows are kept and each counts for more, so the figures stay right. The limit is counted in the application's cache, so several servers need a shared one.

The figures cover only the sites the account may see. **Prepare now** also needs the right to clear stored pages of that site, and **Forward** the right to add redirects.

## Command Palette safety and recovery

The built-in Artisan allow-list contains extension health, HTML-cache diagnosis, HTML-cache clear, and stale-cache processing. Future console options do not become web inputs automatically. Cache clearing and stale processing require explicit confirmation; command-specific abilities still apply even when a command is visible.

Health, cache clear, and stale processing run as encrypted background jobs and require a queue worker. A background run is tried up to three times. HTML-cache diagnosis runs in the current request. A queued notification confirms dispatch, not successful completion; check Background jobs and the application logs when the expected effect does not appear.

Every palette execution records the account, command, status, timing, parameters, output, and exit code. Parameters are encrypted at rest. Output and exception text are limited to 4,000 characters and common secret forms are redacted, but redaction is a backstop rather than permission to enter credentials. Completed command-run records older than 30 days are pruned by default when the daily scheduler task runs.

Cache health is read-only: it shows how many of a site's pages are cached, stale or missing, and has no control that fills the cache. When the counts stay wrong, follow [HTML Cache recovery](../../html-cache/docs/overview.admin.md#invalidation-retries-and-recovery) and verify the selected site's public output after the appropriate recovery operation.

## Background jobs safety and recovery

**Retry** hands an existing failed-job UUID back to Laravel's queue; it does not prove the underlying fault is fixed or that the next attempt will succeed. Inspect the summarised exception, correct the dependency, configuration, data, or code problem, then retry and watch the new job. Bulk retry fails closed if any selected failed-job record is missing.

Deleting a pending database job permanently prevents that queued work from running; it is not equivalent to cancelling or reversing work that has already started. **Remove from queue** is disabled for reserved rows. Deletion atomically requires an unreserved row, so a worker reservation after the table was loaded causes refusal rather than a false success. Confirm the work is no longer required before removal. **Prune queue monitors** removes telemetry records older than 14 days by default, not the business records produced by those jobs. Both actions require confirmation and can be disabled in configuration.

## Health command and stored data

`capell:diagnostics:health` runs installed extension health checks, records a snapshot, and can emit JSON or CSV. It exits unsuccessfully for failed or broken checks; `--strict` also fails for declared checks that are still stubs. Use this command in deployment checks when an exit code is needed rather than inferring success from the colour of one dashboard widget.

Strict JSON mode writes one JSON document containing the overall status, score, counts, and every check result. Preserve its exit code: repair any named extension failure and require a healthy rerun before continuing.

Diagnostics can expose package names and classes, configuration driver names, role counts, queue and job class names, attempts, progress, timestamps, and a shortened first line of job exceptions. Health snapshots store individual check messages. Queue exceptions and health messages may contain operational detail that is not site-scoped or fully secret-redacted, so limit access and apply the host database retention and backup policy accordingly.

---

For how to use Diagnostics, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
