# zenX Backup — Instructions

Version v1.0.0 · Requires Zen Cart 2.2.0, 2.2.1 or 2.2.2 · Author: zenX

## What it does

Site files + database backups from admin at **Tools > Backup**: full (files + database), database-only, or files-only, with images/media optionally included. Backups are stored outside the web root, with a secure admin-only download, daily/weekly scheduling, retention by count and age, and a SHA256 sidecar file for every archive. Manual backups run in the background so large stores do not time out.

## Requirements

Zen Cart 2.2.x only. `mysqldump` and `tar`/`gzip` on the server. For scheduled backups, the ability to add a cron job.

## Install

1. In your Zen Cart admin, go to **Modules > Plugin Manager**.
2. If the plugin is already listed, skip to step 4. Otherwise, upload the
   plugin folder (`JnsBackup`) into your store's
   `zc_plugins/` directory, keeping the version folder inside it
   (`zc_plugins/JnsBackup/v1.0.0/`).
3. In **Modules > Plugin Manager**, find the plugin in the list and click
   **Install**. The installer creates the tables and settings it needs.
4. If your admin profile does not see the new menu item, go to
   **Admin > Admins > Admin Profiles**, edit your profile, and tick the
   new page.
5. Test on a copy of your store first if you can, and take a backup
   (files + database) before installing any plugin.

## Uninstall

Go to **Modules > Plugin Manager**, select the plugin and click
**Uninstall**. Uninstalling removes the plugin's files from the store
and its admin pages. Check the plugin's own notes below for anything
it stores in the database that uninstalling does or does not remove.

## Configure

Settings live on **Tools > Backup** (configuration keys start with `JNS_BACKUP_`):
- **zenX Backup Enabled** (default on) — turns the tool on or off.
- **Scheduled Backups Enabled** (default off) — turn on only after the cron line below is in place.
- **Schedule Frequency** — `daily` or `weekly` (default daily).
- **Schedule Weekday** — 0 = Sunday (used for weekly).
- **Schedule Time** — HH:MM, default 02:30.
- **Schedule Type** — `full`, `database` or `files` (default full).
- **Schedule Includes Images** — on by default.
- **Retention: Keep Newest Backups** — default 7.
- **Retention: Delete Older Than Days** — default 30 (0 = keep by count only).
- **Backup Timezone** — default America/New_York; set it to your store's timezone.

## How to use it

1. Go to **Tools > Backup** and pick Full, Database only, or Files only, then run it. The backup runs in the background; the page shows progress.
2. Download a backup only through the admin page — backups are never linked by a public URL.
3. For scheduled backups, add the cron line shown on Tools > Backup (it runs `admin/zenx_backup_cron.php --check` every 15 minutes as the web user), then turn the schedule on.

Day to day: run a full backup before any plugin, template or bulk-product change, and check the retention settings so old backups are cleaned up automatically.

## Notes and conflicts

Backups are stored in `<site>/private/zenx-backups` when a `private` folder exists outside the web root, with mode 0700/0600 and a deny-all `.htaccess`. If your host does not allow a folder outside the web root, check where the plugin puts them before relying on it.

---
*zenX plugin for Zen Cart. Install on a test copy of your store first, and keep a backup.*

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
