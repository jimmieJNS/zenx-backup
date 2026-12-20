<?php

// Legacy function-name aliases (pre-rename) for companion code.
if (!function_exists('jns_bk_e')) { function jns_bk_e($s) { return zenx_bk_e($s); } }
if (!function_exists('jns_bk_save')) { function jns_bk_save($key, $value) { return zenx_bk_save($key, $value); } }
if (!function_exists('jns_bk_check_token')) { function jns_bk_check_token() { return zenx_bk_check_token(); } }
if (!function_exists('jns_bk_php_cli')) { function jns_bk_php_cli() { return zenx_bk_php_cli(); } }
/** Tools > Backup: zenX site files + database backups. */
require 'includes/application_top.php';
global $db, $messageStack;

require_once __DIR__ . '/includes/classes/ZenxBackupManager.php';

function zenx_bk_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function zenx_bk_save($key, $value) {
    global $db;
    $check = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
        . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
    if ($check->EOF) {
        $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
            . " (configuration_title, configuration_key, configuration_value, configuration_description,"
            . " configuration_group_id, sort_order, date_added) VALUES ('" . zen_db_input($key) . "', '"
            . zen_db_input($key) . "', '" . zen_db_input($value)
            . "', 'Managed on Tools > Backup.', 905, 10, NOW())");
    } else {
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
            . zen_db_input($value) . "' WHERE configuration_key = '" . zen_db_input($key) . "'");
    }
}
function zenx_bk_check_token() {
    global $messageStack;
    if (!isset($_POST['securityToken'])
        || !hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])) {
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_BACKUP));
    }
}
function zenx_bk_php_cli() {
    foreach (['/usr/bin/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, '/usr/bin/php'] as $bin) {
        if (is_executable($bin)) {
            return $bin;
        }
    }
    return 'php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    zenx_bk_check_token();
    $action = (string)($_POST['zenx_bk_action'] ?? '');

    if ($action === 'download') {
        $name = basename((string)($_POST['file'] ?? ''));
        $path = ZenxBackupManager::backupDir() . '/' . $name;
        if (!ZenxBackupManager::validName($name) || !is_file($path)) {
            $messageStack->add_session('Backup file not found.', 'error');
            zen_redirect(zen_href_link(FILENAME_ZENX_BACKUP));
        }
        // Secure download: admin session + CSRF token already verified,
        // file lives outside the web root and is streamed, never linked.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        $fh = fopen($path, 'rb');
        while (!feof($fh)) {
            echo fread($fh, 1048576);
            flush();
        }
        fclose($fh);
        exit;
    }

    if ($action === 'create') {
        $type = (string)($_POST['type'] ?? 'full');
        if (!in_array($type, ZenxBackupManager::TYPES, true)) {
            $type = 'full';
        }
        $images = !empty($_POST['include_images']) ? '1' : '0';
        if (ZenxBackupManager::isRunning()) {
            $messageStack->add_session('A backup is already running. Refresh in a bit.', 'caution');
        } else {
            $cron = __DIR__ . '/zenx_backup_cron.php';
            $log = ZenxBackupManager::ensureDir() . '/.runner.log';
            $cmd = 'nohup ' . escapeshellarg(zenx_bk_php_cli()) . ' ' . escapeshellarg($cron)
                . ' --run --type=' . escapeshellarg($type)
                . ' --images=' . $images . ' --label=manual'
                . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
            exec($cmd);
            $messageStack->add_session(
                'Backup started in the background (' . $type . '). Refresh this page to see it finish.',
                'success');
        }
    } elseif ($action === 'delete') {
        $name = basename((string)($_POST['file'] ?? ''));
        if (ZenxBackupManager::deleteBackup($name)) {
            $messageStack->add_session('Deleted ' . $name . '.', 'success');
        } else {
            $messageStack->add_session('Could not delete that backup.', 'error');
        }
    } elseif ($action === 'settings') {
        zenx_bk_save('JNS_BACKUP_SCHEDULE_ENABLED', !empty($_POST['schedule_enabled']) ? '1' : '0');
        $freq = (string)($_POST['frequency'] ?? 'daily');
        zenx_bk_save('JNS_BACKUP_SCHEDULE_FREQUENCY', $freq === 'weekly' ? 'weekly' : 'daily');
        zenx_bk_save('JNS_BACKUP_SCHEDULE_WEEKDAY',
            (string)max(0, min(6, (int)($_POST['weekday'] ?? 0))));
        $time = trim((string)($_POST['time'] ?? '02:30'));
        zenx_bk_save('JNS_BACKUP_SCHEDULE_TIME',
            preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '02:30');
        $type = (string)($_POST['schedule_type'] ?? 'full');
        zenx_bk_save('JNS_BACKUP_SCHEDULE_TYPE',
            in_array($type, ZenxBackupManager::TYPES, true) ? $type : 'full');
        zenx_bk_save('JNS_BACKUP_SCHEDULE_IMAGES', !empty($_POST['schedule_images']) ? '1' : '0');
        zenx_bk_save('JNS_BACKUP_RETENTION_COUNT',
            (string)max(1, min(365, (int)($_POST['retention_count'] ?? 7))));
        zenx_bk_save('JNS_BACKUP_RETENTION_DAYS',
            (string)max(0, min(3650, (int)($_POST['retention_days'] ?? 30))));
        $tz = trim((string)($_POST['timezone'] ?? date_default_timezone_get()));
        zenx_bk_save('JNS_BACKUP_TIMEZONE',
            in_array($tz, timezone_identifiers_list(), true) ? $tz : date_default_timezone_get());
        $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
        $messageStack->add_session('Backup settings saved.', 'success');
    }
    zen_redirect(zen_href_link(FILENAME_ZENX_BACKUP));
}

$dir = ZenxBackupManager::ensureDir();
$backups = ZenxBackupManager::listBackups();
$status = ZenxBackupManager::status();
$running = ZenxBackupManager::isRunning();
$totalSize = array_sum(array_column($backups, 'size'));
$token = (string)($_SESSION['securityToken'] ?? '');
$cronLine = '*/15 * * * * ' . zenx_bk_php_cli() . ' ' . __DIR__ . '/zenx_backup_cron.php --check';
$weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
  <h1>zenX Backup</h1>
  <p>Site files + database backups, stored outside the web root in
     <code><?php echo zenx_bk_e($dir); ?></code> — never reachable by URL.
     Downloads stream through this page after admin login.</p>

  <?php if ($running) : ?>
    <div class="alert alert-info">Backup running: <?php echo zenx_bk_e($status['type'] ?? ''); ?>
      started <?php echo zenx_bk_e($status['started'] ?? ''); ?>. Refresh to check.</div>
  <?php elseif (($status['state'] ?? '') === 'error') : ?>
    <div class="alert alert-danger">Last backup failed
      (<?php echo zenx_bk_e($status['finished'] ?? ''); ?>):
      <?php echo zenx_bk_e($status['error'] ?? ''); ?></div>
  <?php elseif (($status['state'] ?? '') === 'done') : ?>
    <div class="alert alert-success">Last backup:
      <?php echo zenx_bk_e($status['file'] ?? ''); ?>
      (<?php echo zenx_bk_e(ZenxBackupManager::humanSize((int)($status['size'] ?? 0))); ?>,
      finished <?php echo zenx_bk_e($status['finished'] ?? ''); ?>)</div>
  <?php endif; ?>

  <h2>Create backup now</h2>
  <form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP); ?>">
    <input type="hidden" name="securityToken" value="<?php echo zenx_bk_e($token); ?>">
    <input type="hidden" name="zenx_bk_action" value="create">
    <label>Type
      <select name="type">
        <option value="full">Full — files + database</option>
        <option value="database">Database only</option>
        <option value="files">Files only</option>
      </select>
    </label>
    <label><input type="checkbox" name="include_images" value="1" checked>
      Include images/media (large)</label>
    <button type="submit" class="btn btn-primary" <?php echo $running ? 'disabled' : ''; ?>>
      Create backup</button>
    <p class="help-block">Runs in the background; cache and logs are excluded.
       Full backups of a large catalog can take a while.</p>
  </form>

  <h2>Backups (<?php echo count($backups); ?>,
      <?php echo zenx_bk_e(ZenxBackupManager::humanSize((int)$totalSize)); ?> total)</h2>
  <?php if (!$backups) : ?>
    <p>No backups yet.</p>
  <?php else : ?>
  <table class="table table-striped">
    <thead><tr><th>File</th><th>Type</th><th>Created</th><th>Size</th><th>SHA256</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($backups as $b) : ?>
      <tr>
        <td><?php echo zenx_bk_e($b['name']); ?></td>
        <td><?php echo zenx_bk_e($b['type']); ?></td>
        <td><?php echo zenx_bk_e(date('Y-m-d H:i', $b['mtime'])); ?></td>
        <td><?php echo zenx_bk_e(ZenxBackupManager::humanSize($b['size'])); ?></td>
        <td><code title="<?php echo zenx_bk_e($b['sha256'] ?? ''); ?>">
            <?php echo zenx_bk_e(substr((string)($b['sha256'] ?? ''), 0, 12)); ?>…</code></td>
        <td>
          <form method="post" style="display:inline"
                action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP); ?>">
            <input type="hidden" name="securityToken" value="<?php echo zenx_bk_e($token); ?>">
            <input type="hidden" name="zenx_bk_action" value="download">
            <input type="hidden" name="file" value="<?php echo zenx_bk_e($b['name']); ?>">
            <button type="submit" class="btn btn-default btn-sm">Download</button>
          </form>
          <form method="post" style="display:inline"
                action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP); ?>"
                onsubmit="return confirm('Delete this backup?');">
            <input type="hidden" name="securityToken" value="<?php echo zenx_bk_e($token); ?>">
            <input type="hidden" name="zenx_bk_action" value="delete">
            <input type="hidden" name="file" value="<?php echo zenx_bk_e($b['name']); ?>">
            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h2>Schedule &amp; retention</h2>
  <form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP); ?>">
    <input type="hidden" name="securityToken" value="<?php echo zenx_bk_e($token); ?>">
    <input type="hidden" name="zenx_bk_action" value="settings">
    <p><label><input type="checkbox" name="schedule_enabled" value="1"
      <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_ENABLED', '0') === '1' ? 'checked' : ''; ?>>
      Scheduled backups enabled</label></p>
    <p>
      <label>Frequency
        <select name="frequency">
          <option value="daily" <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_FREQUENCY', 'daily') === 'daily' ? 'selected' : ''; ?>>Daily</option>
          <option value="weekly" <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_FREQUENCY', 'daily') === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
        </select></label>
      <label>Weekday (weekly)
        <select name="weekday">
          <?php foreach ($weekdays as $i => $day) : ?>
            <option value="<?php echo $i; ?>"
              <?php echo (int)ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_WEEKDAY', '0') === $i ? 'selected' : ''; ?>>
              <?php echo $day; ?></option>
          <?php endforeach; ?>
        </select></label>
      <label>Time <input type="time" name="time"
        value="<?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_TIME', '02:30')); ?>"></label>
      <label>Type
        <select name="schedule_type">
          <?php foreach (ZenxBackupManager::TYPES as $t) : ?>
            <option value="<?php echo $t; ?>"
              <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_TYPE', 'full') === $t ? 'selected' : ''; ?>>
              <?php echo ucfirst($t); ?></option>
          <?php endforeach; ?>
        </select></label>
      <label><input type="checkbox" name="schedule_images" value="1"
        <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_IMAGES', '1') === '1' ? 'checked' : ''; ?>>
        Include images</label>
    </p>
    <p>
      <label>Keep newest <input type="number" name="retention_count" min="1" max="365"
        value="<?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_RETENTION_COUNT', '7')); ?>">
        backups</label>
      <label>and delete older than <input type="number" name="retention_days" min="0" max="3650"
        value="<?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_RETENTION_DAYS', '30')); ?>">
        days (0 = count only; newest kept are never deleted)</label>
      <label>Timezone <input type="text" name="timezone"
        value="<?php echo zenx_bk_e(ZenxBackupManager::timezone()); ?>"></label>
    </p>
    <button type="submit" class="btn btn-primary">Save settings</button>
  </form>
  <p class="help-block">Scheduled backups need this cron entry on the server
     (checks every 15 minutes, runs only when due):<br>
     <code><?php echo zenx_bk_e($cronLine); ?></code></p>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
