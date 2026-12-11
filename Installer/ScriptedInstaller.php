<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    public static function settingDefs()
    {
        // key => [title, default]
        return [
            'JNS_BACKUP_ENABLED' => ['zenX Backup Enabled', '1'],
            // Schedule is OFF until the store owner turns it on in
            // Tools > Backup (cron checker must also be installed).
            'JNS_BACKUP_SCHEDULE_ENABLED' => ['Scheduled Backups Enabled', '0'],
            'JNS_BACKUP_SCHEDULE_FREQUENCY' => ['Schedule Frequency (daily|weekly)', 'daily'],
            'JNS_BACKUP_SCHEDULE_WEEKDAY' => ['Schedule Weekday (0=Sunday)', '0'],
            'JNS_BACKUP_SCHEDULE_TIME' => ['Schedule Time (HH:MM)', '02:30'],
            'JNS_BACKUP_SCHEDULE_TYPE' => ['Schedule Type (full|database|files)', 'full'],
            'JNS_BACKUP_SCHEDULE_IMAGES' => ['Schedule Includes Images', '1'],
            'JNS_BACKUP_RETENTION_COUNT' => ['Retention: Keep Newest Backups', '7'],
            'JNS_BACKUP_RETENTION_DAYS' => ['Retention: Delete Older Than Days (0=count only)', '30'],
            'JNS_BACKUP_TIMEZONE' => ['Backup Timezone', 'America/New_York'],
        ];
    }

    protected function executeInstall()
    {
        global $db;
        // Hidden configuration group 905; settings live in Tools > Backup.
        $check = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_id = 905");
        if ($check->EOF) {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                . " (configuration_group_id, configuration_group_title, configuration_group_description, sort_order, visible)"
                . " VALUES (905, 'zenX Backup', 'Site files + database backup settings (Tools > Backup)', 905, 0)");
        } else {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP
                . " SET visible = 0 WHERE configuration_group_id = 905");
        }
        $sort = 10;
        foreach (self::settingDefs() as $key => [$title, $default]) {
            $this->addConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed on Tools > Backup.',
                'configuration_group_id' => 905,
                'sort_order' => $sort++,
            ]);
        }
        zen_deregister_admin_pages(['toolsJnsBackup']);
        zen_register_admin_page('toolsJnsBackup', 'BOX_TOOLS_JNS_BACKUP',
            'FILENAME_JNS_BACKUP', '', 'tools', 'Y', 20);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key)"
            . " SELECT DISTINCT profile_id, 'toolsJnsBackup' FROM " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " WHERE page_key IN ('toolsJnsReportPrice', 'toolsJnsTemplateSettings')");
        parent::executeInstall();
    }

    protected function executeUninstall()
    {
        // Backup archives are kept on uninstall; delete them by hand if wanted.
        zen_deregister_admin_pages(['toolsJnsBackup']);
        $this->deleteConfigurationKeys(array_keys(self::settingDefs()));
        parent::executeUninstall();
    }
}
