# zenX Backup v1.0.4 - Instructions

1. Copy `ZenxBackup` into `zc_plugins/` so the plugin lives at `zc_plugins/ZenxBackup/v1.0.3/`.
2. Install **zenX Backup** from Admin > Plugins > Plugin Manager.
3. Configure it under Tools > zenX Backup.

## Upgrading to v1.0.3

Copy the new `ZenxBackup` folder into `zc_plugins/`, upgrade in Admin > Plugins > Plugin Manager, then delete the old version folder. Settings, configuration keys and backup archives carry over untouched — v1.0.3 is an admin layout cleanup only. Update any cron path to `zc_plugins/ZenxBackup/v1.0.3/admin/zenx_backup_cron.php --check`.

## Upgrading from v1.0.0 or earlier (plugin renamed in v1.0.1)

Copy the `ZenxBackup` folder into `zc_plugins/`, then install **zenX Backup** v1.0.1 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.1 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.
Update any cron path to `zc_plugins/ZenxBackup/v1.0.1/admin/zenx_backup_cron.php --check`.

## v1.0.4 (2026-12-23)

Compatibility widened to Zen Cart 2.0.0-2.2.3 (PHP 8.0+). Installer configuration key writes/deletes now fall back to direct DB writes on 2.0.0. No settings or data changes; upgrade via Plugin Manager as usual and delete the old version folder afterwards.


## v1.0.5 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
