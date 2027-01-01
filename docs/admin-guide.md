# Using Diagnostics

This guide is for the people who keep the site running: operators who check whether everything is healthy before and after a release, and the developers they work with. Diagnostics gives you health panels you can read at a glance, plus a few screens that let you run maintenance tasks safely. The health panels are read-only, so looking at them changes nothing. Two screens, the Command Palette and Background jobs, do take action, so this guide tells you exactly when that happens. Green means healthy. A warning or failure means something needs attention. Every step uses the labels you see on screen.

## Using Diagnostics (how-to)

### How to read the health widgets

1. Open **System health**. Your admin dashboard has one **Site health** card, which sums the checks up and links to this page.
2. Read each panel and check its colour. Green means that area is healthy. A warning or failure colour means it needs attention.
3. The panels you will see are **Setup health**, **Cache health**, **Migrations health**, **Registry health**, **Config drift**, **Content health**, **Content graph** and **Packages installed**. Each shows only to the roles it is for.
4. **Setup health** lists any **Items to complete:**. When there is nothing outstanding it shows "All setup requirements met!".
5. If a panel is green, there is nothing to do. If a panel warns or fails and you are not sure what it means, note the panel name and its message and send it to your developer.

![An operator checks the installed site's health widgets before investigating a deployment or publishing issue.](screenshots/health-widgets-on-the-admin-dashboard.png)

### How to review System health

1. Go to **System health**.
2. Read each panel the same way as on the dashboard: green is healthy, a warning or failure needs attention.
3. Use this screen as your first stop before you change package setup, run a deployment, or alter publishing configuration. It gives you the full picture in one place.
4. If something fails, decide whether it is a thing you can fix yourself (described in the panel) or a thing for a developer, then act or escalate.

Each panel shows only to the roles it is for. If none is for yours and the site is set up, the page says "There is nothing to show you here."

![A super admin reviews system health panels before changing package setup or publishing configuration.](screenshots/system-health-page.png)

### How to see how fast your site is

1. **How fast is your site?** stands on your dashboard. If you arranged the dashboard yourself, open **More actions**, then **Edit dashboard**, and add it. The panel says how long most visitors wait: three of four wait that long or less. The bars show the last seven days.
2. Click **See speed and errors**, or go to **Site health**, then **Speed and errors**. Choose **Last 7 days** or **Last 30 days**, and a site when you have several.
3. **Slowest pages** lists pages for which visitors waited two seconds or more, more than once. **Prepare now** stores the finished page, so the next visitor gets it at once. It shows when your site has a background queue. **Open page** shows it to you.
4. **Pages with errors** lists pages that showed an error instead. Send the address and the day to your developer.
5. **Missing addresses** lists addresses people open although there is no page. Click **Forward** and choose the page that fits. The address leaves the list once it leads somewhere. Addresses that only scanners try are left out.
6. **Suggested improvements** names up to five things that would help, the most urgent first. Open **How to do it** for the steps, or send them to your developer. Capell never changes your server itself. What it cannot see is listed as "Not known".

Capell keeps one visit in ten, and every slow visit and every error. The figures allow for that. "About" beside a number means it was worked out from the visits that were kept. With too few visits the page says so instead of showing a figure. Nothing about the visitor is kept, and entries go after 30 days. Links meant for one person, such as password resets and vouchers, and addresses that look like a code are left out, so a page with such an address is missing here. Pages your web server sends without PHP cannot be seen here.

### How to respond to stale output in Cache health

1. Find **Cache health** on your dashboard or **System health** and select an accessible site.
2. Read **Cached**, **Stale** and **Missing**. The panel only reports: it has no control that fills the cache, and reading it does not change the warmed timestamp.
3. Ask your developer to follow [HTML Cache recovery](../../html-cache/docs/overview.admin.md#invalidation-retries-and-recovery). Diagnose the affected public URL, repair the cause, then use the appropriate invalidation or stale-processing workflow. Stale processing is not a blanket site warm.
4. Verify the selected site's public output and cache state after recovery. **Last warmed: {time}** reflects recorded cached output, not the time a button was pressed.

### How to check pending migrations

1. Find the **Migrations health** panel on your dashboard or on **System health**.
2. Read the status. When everything is up to date it shows **All migrated** along with the **Last batch: {number}** that ran.
3. If it shows **Pending migrations**, the database has changes waiting to be applied. This usually follows a deployment and is a job for your developer.
4. If it shows **Orphaned registrations**, a registered migration no longer matches the files on the site. Note this and pass it to your developer.

### How to review installed packages

1. Go to **System health**.
2. Find the **Packages installed** panel. It lists each package with columns for **Package**, **Version**, **Bundle**, **Commands**, **Health**, **Docs**, **Admin guide**, and **README**.
3. The **Health** column tells you at a glance whether each package is in good shape.
4. Each package shows whether its configuration is **Config published** or **Not published**. "Not published" means the package is using its shipped defaults, which is normal unless you meant to customise it.
5. Use the **Docs**, **Admin guide**, and **README** links to open a package's documentation when you need more detail.

![A developer inspects package maker safety, registered configurators, components, and blocks from the diagnostics dashboard.](screenshots/diagnostics-dashboard.png)

### How to run a maintenance command from the Command Palette

1. Go to **Command Palette**.
2. In the search box (placeholder "Search commands, packages, cache, migrations..."), type what you are looking for. Results are grouped under **Developer tools** and **Commands**.
3. Pick a result. The prompt reads "Select a command to review parameters, permission scope, and confirmation requirements." Review those details before running the command.
4. Fill in any parameters the command asks for.
5. If the command needs confirmation, you will see "This operational command requires confirmation before it runs." For commands that make wider changes you will also see "This command may make broad or destructive operational changes."
6. When a command requires confirmation, tick the checkbox "I understand this command will run on this application."
7. Click **Run** to run it, or **Cancel** to back out without running anything.
8. To read what a command answered, click **Last runs** at the top of the page. It lists the newest runs with who started each and how it ended. Passwords and keys are hidden.

![A developer searches trusted diagnostics and capell commands, reviews required parameters, and sees confirmation state before execution.](screenshots/command-palette-page.png)

### How to audit permissions and roles

1. Go to **Permission Audit**.
2. The table lists each role with how many people hold it and how many permissions it carries. Built-in system roles, such as the super admin, are left out.
3. Run this audit after you install or remove a package, since that can change which permissions exist.
4. If a permission looks uncovered or a role looks wrong, note it and work with your developer to adjust the roles.

![An administrator audits registered permissions and role coverage after installing or removing packages.](screenshots/permission-audit-page.png)

### How to check Background jobs

1. Go to **Site health**, then **Background jobs**.
2. If **Jobs aren't being processed** appears at the top, jobs have been waiting for more than five minutes without starting. Usually the queue worker has stopped. Ask your developer or host to check that `php artisan queue:work` is running.
3. The page opens on **Waiting**. Jobs of the same kind are grouped, so one save that queued nine cache clears shows as one group headed "9 jobs". Each row says when it was queued, such as "3 minutes ago"; hover for the exact time.
4. **Failed** lists jobs that gave up, with the reason. **History** lists jobs the monitor has tracked, with how long each took.
5. To narrow the list, use the **Status**, **Queue**, date and job filters.

To retry a failed job:

1. Open the **Failed** tab.
2. Click **Retry** on a single job to run it again, or select several and click **Retry failed jobs**.
3. To retry everything at once, click **Retry all**. Choose all failed jobs, or one kind of job (the list shows how many of each), then click **Retry**.

To clear a failed job that no longer matters, click **Remove from list**, or select several and use the same button above the table. The job can then no longer be retried.

While any job has failed, the dashboard's **Site needs attention** list shows how many, for people who can open Background jobs. Click **Review** on that item to open this Failed tab.

To remove an unreserved job from the queue:

1. Open the **Waiting** tab.
2. **Remove from queue** is disabled for jobs reserved by a worker. For unreserved work, click it and confirm removal. If a worker reserves the job before deletion, removal is refused. Removing queued work does not cancel or reverse execution that has started.

To prune history:

1. Click **Prune history**.
2. This clears out old tracked-job records so the list stays manageable. It does not affect jobs that are still waiting to run.

![An operator reviews queue monitor history, failed jobs, pending jobs, and retry/delete controls before debugging background work.](screenshots/queue-health-page.png)

## Rolling out Diagnostics (for owners)

Diagnostics is mostly a tool for the people who keep the site running. Decide who looks at it and who is allowed to act from it.

### Start with the health widgets

- The health widgets on your admin dashboard and on **System health** are read-only. Anyone responsible for the site can read them safely. Make these the first thing your team checks when something seems wrong, before escalating.

### Who does what

| Task                                              | Who                                                                                                                                  |
| ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Read the health widgets and **System health**     | Operator or owner: safe to view, nothing can break                                                                                   |
| Read **Cache health** and escalate stale output   | Operator reads; a developer follows [HTML Cache recovery](../../html-cache/docs/overview.admin.md#invalidation-retries-and-recovery) |
| Read **Migrations health** and **Config drift**   | Operator reads; applying migrations or fixing drift is a developer                                                                   |
| Review **Packages installed**                     | Operator or developer                                                                                                                |
| Run a command from **Command Palette**            | Developer: these run real commands, some make broad changes                                                                          |
| Audit **Permission Audit**                        | Administrator reads; changing roles is a developer task                                                                              |
| Act on **Background jobs** (retry, delete, prune) | Operator or developer, depending on the job                                                                                          |

### Read-only versus action

- The health widgets only show you information. Reading them cannot change anything.
- The **Command Palette** and **Background jobs** screens do take action. Use them deliberately, read the confirmation messages, and let your developer run anything marked as making broad or destructive changes.

## Troubleshooting

| What you see                                                 | What it means                                                                                         | What to do                                                                                       |
| ------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| A health panel is green                                      | That area is healthy                                                                                  | Nothing to do                                                                                    |
| **Setup health** lists **Items to complete:**                | Some setup steps are still outstanding                                                                | Work through each listed item until it shows "All setup requirements met!"                       |
| **Cache health** warns                                       | Cached data may be out of date                                                                        | Select the site, read the three counts and ask your developer to follow HTML Cache recovery      |
| **Migrations health** shows **Pending migrations**           | Database changes are waiting to be applied, usually after a deployment                                | Ask your developer to apply the pending migrations                                               |
| **Migrations health** shows **Orphaned registrations**       | A registered migration no longer matches the files on the site                                        | Note it and pass it to your developer                                                            |
| **Config drift** shows **missing**                           | A key in the shipped config is absent from the host. Missing = key in shipped config absent from host | Send the drift details to your developer to reconcile the configuration                          |
| **Config drift** shows **stale**                             | A key in the host config is no longer shipped. Stale = key in host config no longer shipped           | Send the drift details to your developer; when there is none it shows "No config drift detected" |
| A package shows **Not published** under **Config published** | That package is using its shipped default configuration                                               | Normal unless you meant to customise it; otherwise ask your developer to publish its config      |
| A queue job shows **Failed**                                 | A background job did not complete                                                                     | Open **Failed**, read the reason, then click **Retry** or share it with your developer           |
| **Jobs aren't being processed** appears                      | No queue worker is picking up jobs                                                                    | Ask your developer or host to start `php artisan queue:work` and keep it running                 |
| A red check you do not understand                            | A check failed and the message is unclear                                                             | Send the panel name and its message to your developer                                            |
