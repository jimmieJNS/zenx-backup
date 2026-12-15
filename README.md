# zenX Backup v1.0.0

Site files + database backups for Zen Cart 2.2.x, managed in admin at
**Tools > Backup**.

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

1. Copy `JnsBackup` into `zc_plugins/`.
2. Admin > Modules > Plugin Manager > install **zenX Backup**.
3. For scheduled backups, add the cron line shown on Tools > Backup
   (runs `admin/zenx_backup_cron.php --check` every 15 minutes as the
   web user), then enable the schedule on Tools > Backup.
   Schedule is **off by default**.

Requires `tar`, `gzip`, and `mysqldump` on the server. The database
password is passed to mysqldump via environment, never on the command line.

## Restore (manual)

1. Download the archive from Tools > Backup and verify its SHA256.
2. Extract: `tar -xzf zenx-backup-....tar.gz`
3. Files: copy `site/` over the store folder (keep your `configure.php`
   files if moving to a different server/domain).
4. Database: `mysql -u <user> -p <database> < database.sql`
   **Warning:** this replaces the current database contents. Back up first,
   and never load a dump containing DROP/CREATE over a live store unless a
   full restore is really what you want.

Uninstalling the plugin keeps the backup archives; delete them by hand
if you no longer want them.

## License

Licensed under the GNU General Public License v2.0 — see LICENSE.

---

## Install

1. Back up your store files and database, and test on a copy of your store
   first if you can.
2. Unzip the download and copy the plugin folder so the store contains
   `zc_plugins/JnsBackup/v1.0.0/manifest.php` (that is, upload the `JnsBackup`
   folder into `zc_plugins/`, keeping the `v1.0.0` version folder inside it).
   Do not rename the `JnsBackup` folder and do not copy the files loose into
   the store root. No core files are edited.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find the plugin,
   and click **Install**.
4. For scheduled backups, add the cron line shown on **Tools > Backup**
   (it runs the plugin's `admin/zenx_backup_cron.php --check` every
   15 minutes as the web user), then enable the schedule there. The
   schedule is **off by default**. Requires `tar`, `gzip`, and
   `mysqldump` on the server.

## Upgrade

Back up first. Replace `zc_plugins/JnsBackup/v1.0.0/` with the new
package contents (or add the newer version folder) and run the Plugin
Manager upgrade/install as prompted. Existing `JNS_BACKUP_*` settings and
all backup archives are kept; only missing settings/pages are added.

## Uninstall

In **Modules > Plugin Manager**, uninstall **zenX Backup**. That removes
the **Tools > Backup** admin page, the `JNS_BACKUP_*` configuration keys,
and the plugin's hidden configuration group. Also remove the cron line
you added, or it will keep calling a file that no longer exists.

## Data retained / purge (complete removal)

Retained on uninstall, on purpose: all backup archives and their
`.sha256` sidecars in the backup directory — `<site>/private/zenx-backups`
when a `private` folder exists beside the store, otherwise
`<site>/zenx-backups` — plus its `.status.json`, `.last-scheduled`, and
`.runner.log` state files and the deny-all `.htaccess`/`index.html`
guards. Backups contain your full database and files: treat that folder
as sensitive and delete it when you no longer want the archives.

To purge completely after uninstalling: remove the cron line, delete the
`zc_plugins/JnsBackup/` folder, and delete the whole backup directory
named above. If any settings remain (for example after a partial
uninstall), run the SQL below, replacing `PREFIX_` with your Zen Cart
`DB_PREFIX` (often blank):

```sql
DELETE FROM PREFIX_configuration WHERE configuration_key LIKE 'JNS_BACKUP_%';
DELETE FROM PREFIX_configuration_group
 WHERE configuration_group_title = 'zenX Backup';
DELETE FROM PREFIX_admin_pages_to_profiles WHERE page_key = 'toolsJnsBackup';
```

## External services

**None.** The plugin makes no external service calls and uploads nothing
anywhere. Backups are created locally with `mysqldump`/`tar`/`gzip`
(database password passed to `mysqldump` via environment, never on the
command line) and stored on your own server; downloads are streamed only
to a logged-in admin.
