<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = [
    'BOX_TOOLS_ZENX_BACKUP' => 'zenX Backup',
];
$define['BOX_TOOLS_JNS_BACKUP'] = 'zenX Backup'; // legacy language-key alias
return $define;
