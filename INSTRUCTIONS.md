# zenX Backup v1.0.2 - Instructions

1. Copy `ZenxBackup` into `zc_plugins/` so the plugin lives at `zc_plugins/ZenxBackup/v1.0.2/`.
2. Install **zenX Backup** from Admin > Plugins > Plugin Manager.
3. Configure it under Tools > zenX Backup.

## Upgrading from v1.0.0 or earlier (plugin renamed in v1.0.1)

Copy the `ZenxBackup` folder into `zc_plugins/`, then install **zenX Backup** v1.0.2 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.2 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.
Update any cron path to `zc_plugins/ZenxBackup/v1.0.2/admin/zenx_backup_cron.php --check`.

## Upgrading to v1.0.2

Copy the new folder into `zc_plugins/`, upgrade in Admin > Plugins > Plugin Manager, then delete the old version folder. Settings and data carry over.
