<?php
return [
    'pluginVersion' => 'v1.0.5',
    'pluginName' => 'zenX Backup',
    'pluginDescription' => 'Site files + database backups from admin (Tools > Backup): full / database-only / files-only, optional images, backups stored outside the web root, secure admin-only download, daily/weekly schedule via cron checker, retention by count and age, sha256 sidecars. Manual backups run in the background so large stores do not time out.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.5 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.4 2026-12-23: compatibility widened to Zen Cart 2.0.0-2.2.3 (manifest zcVersions now v200/v201/v210/v221/v222/v223; installer configuration key writes/deletes now fall back to direct DB writes on 2.0.0; no settings or data changes). v1.0.3 2026-12-21: admin layout cleanup only - Overview & Create / Backups / Schedule & Retention tabs at the top, sectioned headings with help text, labels left and fields right, backup and settings search, expand/collapse sections, sticky save bar with unsaved-changes warning, compact status cards and badges, light/dark admin support; no configuration, data or backup behavior changes, all form fields and actions unchanged; v1.0.1 2026-12-17: plugin folder and all internal names renamed to zenX (ZenxBackup folder, zenx_* admin page/files/classes/functions, zenx-* CSS/JS ids), with installer migration from the pre-rename registration, admin page, profile grants and stored setting helpers - configuration keys and zenx_ tables unchanged, delete the old plugin folder after installing and update the cron path to the new folder/version; v1.0.0 initial release 2026-12-10 (staging)',
    'github_repo' => '',
    'pluginGroups' => [],
];
