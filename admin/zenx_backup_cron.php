<?php
/**
 * zenX Backup CLI runner (cron + background manual backups).
 *
 * Usage:
 *   php zenx_backup_cron.php --check
 *       Run a scheduled backup if one is due (call every 15 minutes).
 *   php zenx_backup_cron.php --run --type=full|database|files
 *       [--images=0|1] [--label=manual|scheduled|test]
 *
 * CLI only: refuses to run through a web server.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$webRoot = dirname(__DIR__, 4) . '/';
$configure = $webRoot . 'includes/configure.php';
if (!is_file($configure)) {
    fwrite(STDERR, "configure.php not found under {$webRoot}\n");
    exit(1);
}
require $configure;
require __DIR__ . '/includes/classes/ZenxBackupManager.php';

$opts = getopt('', ['check', 'run', 'type::', 'images::', 'label::']);

try {
    if (isset($opts['check'])) {
        $due = ZenxBackupManager::scheduledDue();
        if ($due === null) {
            echo "No scheduled backup due.\n";
            exit(0);
        }
        $result = ZenxBackupManager::create($due['type'], $due['include_images'], 'scheduled');
        ZenxBackupManager::markScheduledDone($due['date']);
        echo 'Scheduled backup created: ' . $result['name'] . ' ('
            . ZenxBackupManager::humanSize($result['size']) . ")\n";
        exit(0);
    }
    if (isset($opts['run'])) {
        $type = (string)($opts['type'] ?? 'full');
        $images = ($opts['images'] ?? '1') !== '0';
        $label = preg_replace('/[^a-z-]/', '', (string)($opts['label'] ?? 'manual')) ?: 'manual';
        $result = ZenxBackupManager::create($type, $images, $label);
        echo 'Backup created: ' . $result['name'] . ' ('
            . ZenxBackupManager::humanSize($result['size']) . ') sha256 '
            . $result['sha256'] . "\n";
        if (!empty($result['pruned'])) {
            echo 'Pruned by retention: ' . implode(', ', $result['pruned']) . "\n";
        }
        exit(0);
    }
    fwrite(STDERR, "Usage: --check | --run --type=full|database|files [--images=0|1] [--label=manual]\n");
    exit(2);
} catch (Throwable $e) {
    fwrite(STDERR, 'Backup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
