<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Backup: filenames (admin). */
if (!defined('FILENAME_ZENX_BACKUP')) {
    define('FILENAME_ZENX_BACKUP', 'zenx_backup');
}
// Legacy constant alias (pre-rename name) for companion plugins/templates.
if (!defined('FILENAME_JNS_BACKUP')) define('FILENAME_JNS_BACKUP', 'zenx_backup');
