<?php
return [
    'pluginVersion' => 'v1.0.2',
    'pluginName' => 'zenX Backup',
    'pluginDescription' => 'Site files + database backups from admin (Tools > Backup): full / database-only / files-only, optional images, backups stored outside the web root, secure admin-only download, daily/weekly schedule via cron checker, retention by count and age, sha256 sidecars. Manual backups run in the background so large stores do not time out.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.2 2026-12-20: configuration group resolved by title instead of hard-coded id 905 (never hijacks another plugin group), Superuser profile grant added, timezone default is now the store timezone instead of a fixed zone; v1.0.1 2026-12-17: plugin folder and all internal names renamed to zenX (ZenxBackup folder, zenx_* admin page/files/classes/functions, zenx-* CSS/JS ids), with installer migration from the pre-rename registration, admin page, profile grants and stored setting helpers - configuration keys and zenx_ tables unchanged, delete the old plugin folder after installing and update the cron path to the new folder/version; v1.0.0 initial release 2026-12-10 (staging)',
    'github_repo' => '',
    'pluginGroups' => [],
];
