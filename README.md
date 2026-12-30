# zenX Backup v1.0.4

Site files + database backups for Zen Cart 2.0.0-2.2.3, managed in admin at
**Tools > zenX Backup**.

## Features

- Backup types: **Full** (files + database), **Database only**, **Files only**;
  images/media can be included or skipped.
- Archives are `.tar.gz` with `backup-info.json`, `database.sql` (mysqldump),
  and `site/` (store files; `cache/`, `logs/`, `bmz_cache/`, `pub/` excluded).
- Stored **outside the web root** (`<site>/private/zenx-backups` when a
  `private` folder exists), mode 0700/0600, with a deny-all `.htaccess`.
- **Secure download**: streamed through the admin page after admin login +
  CSRF token; backups are never linked by URL.
- Manual backups run in the background (no web timeout on large catalogs).
- **Schedule**: daily or weekly at a set time/timezone, via a cron checker.
- **Retention**: always keep the newest N backups; delete older ones past
  the age limit. SHA256 sidecar written for every archive; gzip integrity
  verified before a backup is published.

## Install

1. Copy `ZenxBackup` into `zc_plugins/`.
2. Admin > Modules > Plugin Manager > install **zenX Backup**.
3. For scheduled backups, add the cron line shown on Tools > zenX Backup
   (runs `admin/zenx_backup_cron.php --check` every 15 minutes as the
   web user), then enable the schedule on Tools > zenX Backup.
   Schedule is **off by default**.

Requires `tar`, `gzip`, and `mysqldump` on the server. The database
password is passed to mysqldump via environment, never on the command line.

## Restore (manual)

1. Download the archive from Tools > zenX Backup and verify its SHA256.
2. Extract: `tar -xzf zenx-backup-....tar.gz`
3. Files: copy `site/` over the store folder (keep your `configure.php`
   files if moving to a different server/domain).
4. Database: `mysql -u <user> -p <database> < database.sql`
   **Warning:** this replaces the current database contents. Back up first,
   and never load a dump containing DROP/CREATE over a live store unless a
   full restore is really what you want.

Uninstalling the plugin keeps the backup archives; delete them by hand
if you no longer want them.

## Upgrading to v1.0.3

Copy the new `ZenxBackup` folder into `zc_plugins/`, upgrade in Admin > Plugins > Plugin Manager, then delete the old version folder. Settings, configuration keys and backup archives carry over untouched — v1.0.3 is an admin layout cleanup only (tabbed Overview & Create / Backups / Schedule & Retention pages). Update any cron path to `zc_plugins/ZenxBackup/v1.0.3/admin/zenx_backup_cron.php --check`.

## Upgrading from v1.0.0 or earlier (plugin renamed in v1.0.1)

Copy the `ZenxBackup` folder into `zc_plugins/`, then install **zenX Backup** v1.0.1 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.1 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.
Update any cron path to `zc_plugins/ZenxBackup/v1.0.1/admin/zenx_backup_cron.php --check`.

## v1.0.4 (2026-12-23)

Compatibility widened to Zen Cart 2.0.0-2.2.3 (PHP 8.0+). Installer configuration key writes/deletes now fall back to direct DB writes on 2.0.0. No settings or data changes; upgrade via Plugin Manager as usual and delete the old version folder afterwards.


## v1.0.5 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
