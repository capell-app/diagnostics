Whoever looks after your site gets a few admin pages for checking on its health. A System Health dashboard shows cards for setup and migrations, and for the cache and for settings files that have drifted from Capell's defaults.

The queue page lists failed background jobs, which are tasks that run behind the scenes, with the first line of each error. People with the right permission can retry them, though a retry only hands the job back and does not show the fault has gone. When jobs wait in the database, people with the remove permission can take one out of the queue. The Command Palette page runs four maintenance commands from the admin. One is a health check and three are for HTML Cache. Clearing the cache or processing stale pages asks for a confirmation tick first.

Diagnostics reports what is wrong when someone opens it. It sends no alerts and does not watch the site from outside. Commands that run in the background need the process that runs your jobs to be up.

Every command run from the palette is logged for 30 days, with who ran it and what it printed, and common secrets are hidden.
