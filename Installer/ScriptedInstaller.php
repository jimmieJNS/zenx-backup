<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys/
     *  addConfigurationGroup) arrived in Zen Cart 2.0.1; on 2.0.0 do the
     *  same work directly. addConfigurationGroup also changed signature:
     *  2.0.1 takes (string $title, array $properties), 2.1+ takes
     *  (array $properties). */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION, $data);
    }

    private function zenxDeleteConfigurationKeys(array $keys): void
    {
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
            return;
        }
        if (empty($keys)) return;
        global $db;
        $list = implode("','", array_map(static fn ($v) => $db->prepare_input((string)$v), $keys));
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key IN ('" . $list . "')");
    }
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

    /**
     * v1.0.1 rename migration. Releases up to v1.0.0 shipped under
     * the legacy plugin folder/identity named in $legacy below;
     * v1.0.1 ships as ZenxBackup with zenx_* names throughout.
     * Configuration keys and zenx_ tables did not change, so all
     * merchant settings and data carry over untouched. This moves
     * the legacy plugin registration history and admin-profile
     * access to the new names, removes the legacy registration and
     * admin page, and rewrites stored set_function/use_function
     * references that named legacy helpers. The legacy strings in
     * this one method are kept solely to find and migrate them.
     * After installing v1.0.1 the old plugin folder can be
     * deleted and update any cron path to the new folder/version.
     */
    private function migrateRenamedPlugin(): void
    {
        global $db;
        $legacy = [
            'unique_key' => 'JnsBackup',
            'page_keys' => ['toolsJnsBackup' => 'toolsZenxBackup'],
            'stored_refs' => ['jns_bk_' => 'zenx_bk_', 'jns_backup' => 'zenx_backup', 'JnsBackup' => 'ZenxBackup'],
        ];
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $tableExists = static function (string $table) use ($db): bool {
            $check = $db->Execute("SHOW TABLES LIKE '" . str_replace('_', '\\_', $table) . "'");
            return !$check->EOF;
        };
        $versionsTable = $prefix . 'plugin_control_versions';
        if ($tableExists($versionsTable)) {
            $db->Execute("UPDATE `" . $versionsTable . "` SET unique_key = 'ZenxBackup'"
                . " WHERE unique_key = '" . zen_db_input($legacy['unique_key']) . "'");
        }
        $pluginTable = defined('TABLE_PLUGIN_CONTROL')
            ? TABLE_PLUGIN_CONTROL
            : $prefix . 'plugin_control';
        if ($tableExists($pluginTable)) {
            $db->Execute("DELETE FROM `" . $pluginTable . "` WHERE unique_key = '"
                . zen_db_input($legacy['unique_key']) . "'");
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES
            : $prefix . 'admin_pages_to_profiles';
        if ($tableExists($profilesTable)) {
            foreach ($legacy['page_keys'] as $oldKey => $newKey) {
                $db->Execute("INSERT IGNORE INTO `" . $profilesTable . "` (profile_id, page_key)"
                    . " SELECT profile_id, '" . zen_db_input($newKey) . "' FROM `" . $profilesTable . "`"
                    . " WHERE page_key = '" . zen_db_input($oldKey) . "'");
                $db->Execute("DELETE FROM `" . $profilesTable . "` WHERE page_key = '"
                    . zen_db_input($oldKey) . "'");
            }
        }
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(array_keys($legacy['page_keys']));
        }
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION
            : $prefix . 'configuration';
        if ($tableExists($configTable) && !empty($legacy['stored_refs'])) {
            $where = [];
            foreach (array_keys($legacy['stored_refs']) as $oldRef) {
                $where[] = "INSTR(set_function, '" . zen_db_input($oldRef) . "') > 0";
                $where[] = "INSTR(use_function, '" . zen_db_input($oldRef) . "') > 0";
            }
            $rows = $db->Execute("SELECT configuration_id, set_function, use_function FROM `"
                . $configTable . "` WHERE " . implode(' OR ', $where));
            while (!$rows->EOF) {
                $setFunction = str_replace(array_keys($legacy['stored_refs']),
                    array_values($legacy['stored_refs']), (string)($rows->fields['set_function'] ?? ''));
                $useFunction = str_replace(array_keys($legacy['stored_refs']),
                    array_values($legacy['stored_refs']), (string)($rows->fields['use_function'] ?? ''));
                $db->Execute("UPDATE `" . $configTable . "` SET set_function = '"
                    . zen_db_input($setFunction) . "', use_function = '"
                    . zen_db_input($useFunction) . "' WHERE configuration_id = "
                    . (int)$rows->fields['configuration_id']);
                $rows->MoveNext();
            }
        }
    }

    protected function executeInstall()
    {
        $this->migrateRenamedPlugin();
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
            $this->zenxAddConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed on Tools > Backup.',
                'configuration_group_id' => 905,
                'sort_order' => $sort++,
            ]);
        }
        zen_deregister_admin_pages(['toolsZenxBackup']);
        zen_register_admin_page('toolsZenxBackup', 'BOX_TOOLS_ZENX_BACKUP',
            'FILENAME_ZENX_BACKUP', '', 'tools', 'Y', 20);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key)"
            . " SELECT DISTINCT profile_id, 'toolsZenxBackup' FROM " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " WHERE page_key IN ('toolsJnsReportPrice', 'toolsJnsTemplateSettings')");
        parent::executeInstall();
    }


    protected function executeUpgrade($oldVersion = null)
    {
        // Rename release: migrate the pre-rename registration, then
        // run the idempotent install steps (settings/data preserved).
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }
    /** Remove this plugin's Configuration section once its keys are
     *  gone. Only deletes the group row when no configuration rows
     *  remain in it, so a shared group (e.g. the common "zenX"
     *  group) survives while another plugin still uses it. */
    private function zenxDeleteEmptyConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        $db->Execute("DELETE FROM " . $groupTable
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'"
            . " AND NOT EXISTS (SELECT 1 FROM " . $configTable
            . " WHERE " . $configTable . ".configuration_group_id = "
            . $groupTable . ".configuration_group_id)");
    }

    /** Hide this plugin's Configuration section on uninstall while
     *  keeping its setting values for a reinstall (documented in
     *  README/INSTRUCTIONS, with purge SQL there). */
    private function zenxHideConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $db->Execute("UPDATE " . $groupTable . " SET visible = 0"
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'");
    }



    protected function executeUninstall()
    {
        // Backup archives are kept on uninstall; delete them by hand if wanted.
        zen_deregister_admin_pages(['toolsZenxBackup']);
        $this->zenxDeleteConfigurationKeys(array_keys(self::settingDefs()));
        $this->zenxDeleteEmptyConfigurationGroup('zenX Backup');
        parent::executeUninstall();
    }
}
