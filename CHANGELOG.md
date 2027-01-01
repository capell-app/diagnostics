# Changelog

All notable changes to `capell-app/diagnostics` will be documented in this file.

## Unreleased

- **How fast is your site?**, a panel on the dashboard, says in one sentence how long most visitors wait, with the last seven days beside it. **Speed and errors**, below **Site health**, lists the slowest pages, the pages with errors and the missing addresses people often open. From there you open a page, have it prepared or forward the address. Capell keeps one visit in ten, and every slow visit and error, after the visitor has the page. It keeps the page, the day, the result and the time, and nothing about the visitor. Links that open something for one person, such as resets, invitations and vouchers, are left out. Entries go after 30 days, also without a scheduler. At most 5,000 are written a day (`page_visits.per_day`). Pages your web server sends without PHP are not counted. People need the new permission **View:SpeedAndErrorsPage**, and see only their own sites. A dashboard you arranged yourself keeps what you chose: add the panel there with **Edit dashboard**. Run the new migration and `php artisan filament:assets`.
- **Suggested improvements** on **Speed and errors** names up to five things that would help, such as switching stored pages on, starting the queue worker or making room on the disk. Each says why, what it brings and how to do it. Capell never changes the server itself, and says what it cannot see.
- **Last runs** on the **Command Palette** shows who ran which command, when, how it ended and what it answered.
- More kinds of passwords and keys are hidden in the answers of commands, and now also in the errors on **Background jobs**.
- A command that needs your tick says so beside the box when you forget it. Before, the page showed an error.
- **Remove from list** on the **Failed** tab of **Background jobs** takes jobs that will never succeed off the list, one or several at once, after asking. The warning on the dashboard goes with them. It needs the permission to delete background jobs.
- The **Tailwind build status** card is gone from **System health**. It looked for files Capell never writes, so it was red on every site.
- **Site health** no longer calls a site healthy when the checks of its extensions could not run, and one check whose code cannot be loaded no longer stops the others.
- An extension that is switched off is no longer reported as a problem.
- Lists you changed in a configuration file, such as protected addresses, no longer count as configuration drift.
- The figure for the oldest waiting job counts from when the job was due. Jobs planned for later and jobs being worked on no longer look like a delay.
- The **Content health** card shows only where an extension checks content. Before, it was an empty heading.
- Cache health reads the stored copies in blocks and the permissions are written only when one is missing, so large sites open these screens sooner.
- A job that cannot be tried again or removed says why and what to do next. The message about a fault links to System health for people who may open it.
- **Site health** on the dashboard shows the last result at once, for up to an hour, and checks again after the page was sent. Before, every visit ran all checks of all extensions again, which took most of a minute on a busy site. The first time it comes by itself, so the other panels do not wait for it.
- The figures of background jobs count the days that are kept (`queue_monitor.retention_days`, 14 by default) and use a new index. They read every job the site had ever run. Run your migrations; with a million jobs the index can take a minute.
- Old rows of background jobs are cleared every day, in small portions, when `queue_monitor.prune_enabled` is on. Before, only the button on **Background jobs** did it, and `capell:diagnostics:prune` was never scheduled. **The first run after you update removes everything older than your setting.**
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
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
