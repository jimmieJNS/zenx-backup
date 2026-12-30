<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }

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
            zen_redirect(zen_href_link(FILENAME_ZENX_BACKUP, 'tab=backups'));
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
        $tz = trim((string)($_POST['timezone'] ?? 'America/New_York'));
        zenx_bk_save('JNS_BACKUP_TIMEZONE',
            in_array($tz, timezone_identifiers_list(), true) ? $tz : 'America/New_York');
        $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
        $messageStack->add_session('Backup settings saved.', 'success');
    }
    $zenxBkRedirectTab = $action === 'settings' ? 'schedule'
        : ($action === 'delete' ? 'backups' : 'overview');
    zen_redirect(zen_href_link(FILENAME_ZENX_BACKUP, 'tab=' . $zenxBkRedirectTab));
}

$dir = ZenxBackupManager::ensureDir();
$backups = ZenxBackupManager::listBackups();
$status = ZenxBackupManager::status();
$running = ZenxBackupManager::isRunning();
$totalSize = array_sum(array_column($backups, 'size'));
$token = (string)($_SESSION['securityToken'] ?? '');
$cronLine = '*/15 * * * * ' . zenx_bk_php_cli() . ' ' . __DIR__ . '/zenx_backup_cron.php --check';
$weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$zenxBkTabs = [
    'overview' => 'Overview & Create',
    'backups' => 'Backups',
    'schedule' => 'Schedule & Retention',
];
$zenxBkTab = (string)($_GET['tab'] ?? 'overview');
if (!isset($zenxBkTabs[$zenxBkTab])) {
    $zenxBkTab = 'overview';
}
$scheduleEnabled = ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_ENABLED', '0') === '1';

?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-bk-admin .zbk-head{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.zenx-bk-admin .zbk-badge{display:inline-block;padding:1px 9px;border-radius:10px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;vertical-align:2px}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-badge,body.zenx-dark .zenx-bk-admin .zbk-badge{background:#2c3846;color:#c7d5e4}
.zenx-bk-admin .zbk-badge-on{background:#dcf2e3;color:#166534}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-badge-on,body.zenx-dark .zenx-bk-admin .zbk-badge-on{background:#173d27;color:#86efac}
.zenx-bk-admin .zbk-badge-off{background:#f1f5f9;color:#64748b}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-badge-off,body.zenx-dark .zenx-bk-admin .zbk-badge-off{background:#2c3846;color:#9aa7b5}
.zenx-bk-admin .zbk-badge-warn{background:#fef3c7;color:#92400e}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-badge-warn,body.zenx-dark .zenx-bk-admin .zbk-badge-warn{background:#453208;color:#fcd34d}
.zenx-bk-admin .zbk-tabs{margin:10px 0 16px}
.zenx-bk-admin .zbk-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:0 0 14px}
.zenx-bk-admin .zbk-card{border:1px solid #dbe4ef;border-radius:10px;background:#fff;padding:12px 14px}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-card,body.zenx-dark .zenx-bk-admin .zbk-card{background:#232b36;border-color:#333c48}
.zenx-bk-admin .zbk-card-label{color:#64748b;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-card-label,body.zenx-dark .zenx-bk-admin .zbk-card-label{color:#9aa7b5}
.zenx-bk-admin .zbk-card-value{font-size:20px;font-weight:700;margin-top:2px;word-break:break-word}
.zenx-bk-admin .zbk-card-help{color:#64748b;font-size:13px;margin-top:2px}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-card-help,body.zenx-dark .zenx-bk-admin .zbk-card-help{color:#9aa7b5}
.zenx-bk-admin .zbk-section{border:1px solid #dbe4ef;border-radius:10px;margin:0 0 14px;background:#fff}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-section,body.zenx-dark .zenx-bk-admin .zbk-section{background:#232b36;border-color:#333c48}
.zenx-bk-admin .zbk-section>summary{cursor:pointer;padding:14px 16px;list-style:none}
.zenx-bk-admin .zbk-section>summary::-webkit-details-marker{display:none}
.zenx-bk-admin .zbk-section>summary:before{content:"\25B8";display:inline-block;margin-right:8px;color:#2b6cb0;font-weight:700}
.zenx-bk-admin .zbk-section[open]>summary:before{content:"\25BE"}
.zenx-bk-admin .zbk-section-title{font-size:17px;font-weight:700}
.zenx-bk-admin .zbk-section-help{display:block;margin:4px 0 0 22px;color:#64748b;font-size:13px}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-section-help,body.zenx-dark .zenx-bk-admin .zbk-section-help{color:#9aa7b5}
.zenx-bk-admin .zbk-body{padding:2px 16px 14px}
.zenx-bk-admin .zbk-row{display:grid;grid-template-columns:minmax(220px,340px) 1fr;gap:8px 22px;padding:11px 0;border-bottom:1px solid #e8eef5;align-items:start}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-row,body.zenx-dark .zenx-bk-admin .zbk-row{border-color:#333c48}
.zenx-bk-admin .zbk-row:last-child{border-bottom:0}
.zenx-bk-admin .zbk-label label{margin:6px 0 2px;font-weight:600}
.zenx-bk-admin .zbk-help{display:block;color:#64748b;font-size:13px}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-help,body.zenx-dark .zenx-bk-admin .zbk-help{color:#9aa7b5}
.zenx-bk-admin .zbk-field select,.zenx-bk-admin .zbk-field input[type="text"],.zenx-bk-admin .zbk-field input[type="number"],.zenx-bk-admin .zbk-field input[type="time"]{max-width:420px}
.zenx-bk-admin .zbk-field .checkbox{margin:6px 0 0}
.zenx-bk-admin .zbk-toolbar{display:flex;gap:14px;flex-wrap:wrap;align-items:end;margin:6px 0 14px}
.zenx-bk-admin .zbk-search{flex:1 1 280px}
.zenx-bk-admin .zbk-search label{font-weight:700;margin-bottom:4px}
.zenx-bk-admin .zbk-tools{display:flex;gap:8px}
.zenx-bk-admin .zbk-btn{background:#fff;color:#1b3a5c;border:1px solid #b9c9dc;font-weight:600}
.zenx-bk-admin .zbk-btn:hover{background:#e8eef5;color:#1b3a5c}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-btn,body.zenx-dark .zenx-bk-admin .zbk-btn{background:#2c3846;color:#e6edf5;border-color:#46566b}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-btn:hover,body.zenx-dark .zenx-bk-admin .zbk-btn:hover{background:#37465a;color:#fff}
.zenx-bk-admin .zbk-count{flex-basis:100%;margin:0;color:#64748b}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-count,body.zenx-dark .zenx-bk-admin .zbk-count{color:#9aa7b5}
.zenx-bk-admin .zbk-note{background:#eef5fc;border:1px solid #c9def2;border-radius:8px;padding:9px 12px;margin:0 0 14px;word-break:break-word}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-note,body.zenx-dark .zenx-bk-admin .zbk-note{background:#16222f;border-color:#2b4a68}
.zenx-bk-admin .zbk-savebar{position:sticky;bottom:0;z-index:20;display:flex;gap:14px;align-items:center;justify-content:space-between;flex-wrap:wrap;background:#fff;border-top:2px solid #dbe4ef;padding:12px 4px;margin-top:14px}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-savebar,body.zenx-dark .zenx-bk-admin .zbk-savebar{background:#1e242e;border-color:#333c48}
.zenx-bk-admin .zbk-dirty{color:#64748b;font-weight:600}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-dirty,body.zenx-dark .zenx-bk-admin .zbk-dirty{color:#9aa7b5}
.zenx-bk-admin .zbk-savebar.zbk-dirty-on{border-top-color:#d97706}
.zenx-bk-admin .zbk-savebar.zbk-dirty-on .zbk-dirty{color:#b45309}
body.zenx-admin-skin.zenx-dark .zenx-bk-admin .zbk-savebar.zbk-dirty-on .zbk-dirty,body.zenx-dark .zenx-bk-admin .zbk-savebar.zbk-dirty-on .zbk-dirty{color:#fbbf24}
.zenx-bk-admin .zbk-table-wrap{overflow-x:auto}
.zenx-bk-admin .zbk-actions{white-space:nowrap}
.zenx-bk-admin .zbk-actions form{display:inline}
@media(max-width:700px){
 .zenx-bk-admin .zbk-row{grid-template-columns:1fr;gap:2px}
 .zenx-bk-admin .zbk-section-help{margin-left:0}
 .zenx-bk-admin .zbk-body{padding:2px 10px 12px}
 .zenx-bk-admin .zbk-section>summary{padding:12px 10px}
}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zenx-bk-admin">
  <div class="zbk-head">
    <h1>zenX Backup</h1>
    <span class="zbk-badge">v1.0.5</span>
    <?php if ($running) : ?>
      <span class="zbk-badge zbk-badge-warn">Backup running</span>
    <?php endif; ?>
    <span class="zbk-badge <?php echo $scheduleEnabled ? 'zbk-badge-on' : 'zbk-badge-off'; ?>">
      Schedule <?php echo $scheduleEnabled ? 'on' : 'off'; ?></span>
  </div>
  <p>Site files + database backups, stored outside the web root in
     <code><?php echo zenx_bk_e($dir); ?></code> — never reachable by URL.
     Downloads stream through this page after admin login.</p>

  <ul class="nav nav-tabs zbk-tabs">
    <?php foreach ($zenxBkTabs as $key => $label) : ?>
      <li class="<?php echo $key === $zenxBkTab ? 'active' : ''; ?>">
        <a href="<?php echo zenx_bk_e(zen_href_link(FILENAME_ZENX_BACKUP, 'tab=' . $key)); ?>"><?php echo zenx_bk_e($label); ?><?php if ($key === 'backups') : ?> <span class="zbk-badge"><?php echo count($backups); ?></span><?php endif; ?></a>
      </li>
    <?php endforeach; ?>
  </ul>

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

<?php if ($zenxBkTab === 'overview') : ?>

  <div class="zbk-cards">
    <div class="zbk-card">
      <div class="zbk-card-label">Backups stored</div>
      <div class="zbk-card-value"><?php echo count($backups); ?></div>
      <div class="zbk-card-help"><?php echo zenx_bk_e(ZenxBackupManager::humanSize((int)$totalSize)); ?> total</div>
    </div>
    <div class="zbk-card">
      <div class="zbk-card-label">Schedule</div>
      <div class="zbk-card-value"><?php echo $scheduleEnabled ? 'On' : 'Off'; ?></div>
      <div class="zbk-card-help"><?php echo $scheduleEnabled
          ? zenx_bk_e(ucfirst(ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_FREQUENCY', 'daily'))
              . ' at ' . ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_TIME', '02:30')
              . ' (' . ZenxBackupManager::timezone() . ')')
          : 'Turn it on under Schedule &amp; Retention'; ?></div>
    </div>
    <div class="zbk-card">
      <div class="zbk-card-label">Retention</div>
      <div class="zbk-card-value">Keep <?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_RETENTION_COUNT', '7')); ?></div>
      <div class="zbk-card-help">Delete older than <?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_RETENTION_DAYS', '30')); ?> days (0 = count only)</div>
    </div>
    <div class="zbk-card">
      <div class="zbk-card-label">Storage</div>
      <div class="zbk-card-value">Outside web root</div>
      <div class="zbk-card-help"><code><?php echo zenx_bk_e($dir); ?></code></div>
    </div>
  </div>

  <details class="zbk-section" open>
    <summary>
      <span class="zbk-section-title">Create backup now</span>
      <?php if ($running) : ?><span class="zbk-badge zbk-badge-warn">Running</span><?php endif; ?>
      <span class="zbk-section-help">Runs in the background; cache and logs are excluded. Full backups of a large catalog can take a while.</span>
    </summary>
    <div class="zbk-body">
      <form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP, 'tab=overview'); ?>">
        <input type="hidden" name="securityToken" value="<?php echo zenx_bk_e($token); ?>">
        <input type="hidden" name="zenx_bk_action" value="create">
        <div class="zbk-row">
          <div class="zbk-label">
            <label for="zbk-type">Type</label>
            <span class="zbk-help">Full is files + database. Database only and files only make smaller, faster archives.</span>
          </div>
          <div class="zbk-field">
            <select id="zbk-type" name="type" class="form-control">
              <option value="full">Full — files + database</option>
              <option value="database">Database only</option>
              <option value="files">Files only</option>
            </select>
          </div>
        </div>
        <div class="zbk-row">
          <div class="zbk-label">
            <label for="zbk-include-images">Images / media</label>
            <span class="zbk-help">Including images makes the archive much larger. Leave off for a quicker files backup.</span>
          </div>
          <div class="zbk-field">
            <div class="checkbox">
              <label><input type="checkbox" id="zbk-include-images" name="include_images" value="1" checked>
                Include images/media (large)</label>
            </div>
          </div>
        </div>
        <div class="zbk-row">
          <div class="zbk-label">
            <label>Start</label>
            <span class="zbk-help">The backup runs in the background — refresh this page to see it finish, then find it under the Backups tab.</span>
          </div>
          <div class="zbk-field">
            <button type="submit" class="btn btn-primary" <?php echo $running ? 'disabled' : ''; ?>>
              Create backup</button>
          </div>
        </div>
      </form>
    </div>
  </details>

  <details class="zbk-section">
    <summary>
      <span class="zbk-section-title">About these backups</span>
      <span class="zbk-section-help">Where archives live, how downloads work, and what is left out.</span>
    </summary>
    <div class="zbk-body">
      <div class="zbk-row">
        <div class="zbk-label"><label>Storage</label></div>
        <div class="zbk-field">Archives are stored outside the web root in
          <code><?php echo zenx_bk_e($dir); ?></code> and are never reachable by URL.</div>
      </div>
      <div class="zbk-row">
        <div class="zbk-label"><label>Downloads</label></div>
        <div class="zbk-field">Downloads stream through this page after admin login, from the Backups tab.</div>
      </div>
      <div class="zbk-row">
        <div class="zbk-label"><label>Excluded</label></div>
        <div class="zbk-field">Cache and logs are excluded. Images/media are included only when the box above is checked.</div>
      </div>
      <div class="zbk-row">
        <div class="zbk-label"><label>Restore</label></div>
        <div class="zbk-field">Restore is manual: download the archive, verify its SHA256, then follow the restore steps in the module README. There is no one-click restore here, on purpose.</div>
      </div>
    </div>
  </details>

<?php elseif ($zenxBkTab === 'backups') : ?>

  <details class="zbk-section" open>
    <summary>
      <span class="zbk-section-title">Backups</span>
      <span class="zbk-badge"><?php echo count($backups); ?></span>
      <span class="zbk-badge"><?php echo zenx_bk_e(ZenxBackupManager::humanSize((int)$totalSize)); ?> total</span>
      <span class="zbk-section-help">Download streams the archive through this page after admin login. Delete removes the archive and its SHA256 sidecar.</span>
    </summary>
    <div class="zbk-body">
      <div class="zbk-toolbar">
        <div class="zbk-search">
          <label for="zbk-backup-search">Search backups</label>
          <input id="zbk-backup-search" type="search" class="form-control"
                 placeholder="Filter by file name, type or date">
        </div>
        <p class="zbk-count" id="zbk-backup-count"><?php echo count($backups); ?> backup<?php echo count($backups) === 1 ? '' : 's'; ?></p>
      </div>
      <?php if (!$backups) : ?>
        <p>No backups yet. Create one from the Overview &amp; Create tab.</p>
      <?php else : ?>
      <div class="zbk-table-wrap">
      <table class="table table-striped" id="zbk-backup-table">
        <thead><tr><th>File</th><th>Type</th><th>Created</th><th>Size</th><th>SHA256</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($backups as $b) : ?>
          <tr>
            <td><?php echo zenx_bk_e($b['name']); ?></td>
            <td><span class="zbk-badge"><?php echo zenx_bk_e($b['type']); ?></span></td>
            <td><?php echo zenx_bk_e(date('Y-m-d H:i', $b['mtime'])); ?></td>
            <td><?php echo zenx_bk_e(ZenxBackupManager::humanSize($b['size'])); ?></td>
            <td><code title="<?php echo zenx_bk_e($b['sha256'] ?? ''); ?>">
                <?php echo zenx_bk_e(substr((string)($b['sha256'] ?? ''), 0, 12)); ?>…</code></td>
            <td class="zbk-actions">
              <form method="post"
                    action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP, 'tab=backups'); ?>">
                <input type="hidden" name="securityToken" value="<?php echo zenx_bk_e($token); ?>">
                <input type="hidden" name="zenx_bk_action" value="download">
                <input type="hidden" name="file" value="<?php echo zenx_bk_e($b['name']); ?>">
                <button type="submit" class="btn btn-default btn-sm">Download</button>
              </form>
              <form method="post"
                    action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP, 'tab=backups'); ?>"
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
      </div>
      <p class="zbk-count" id="zbk-backup-none" style="display:none">No backups match that search.</p>
      <?php endif; ?>
    </div>
  </details>

<?php else : ?>

  <form method="post" id="zbk-settings-form" action="<?php echo zen_href_link(FILENAME_ZENX_BACKUP, 'tab=schedule'); ?>">
    <input type="hidden" name="securityToken" value="<?php echo zenx_bk_e($token); ?>">
    <input type="hidden" name="zenx_bk_action" value="settings">

    <div class="zbk-toolbar">
      <div class="zbk-search">
        <label for="zbk-settings-search">Search settings</label>
        <input id="zbk-settings-search" type="search" class="form-control"
               placeholder="Filter settings by name or description">
      </div>
      <div class="zbk-tools">
        <button type="button" class="btn zbk-btn" id="zbk-expand">Expand all</button>
        <button type="button" class="btn zbk-btn" id="zbk-collapse">Collapse all</button>
      </div>
      <p class="zbk-count" id="zbk-settings-count"></p>
    </div>

    <details class="zbk-section zbk-set-section" open>
      <summary>
        <span class="zbk-section-title">Schedule</span>
        <span class="zbk-badge <?php echo $scheduleEnabled ? 'zbk-badge-on' : 'zbk-badge-off'; ?>"><?php echo $scheduleEnabled ? 'On' : 'Off'; ?></span>
        <span class="zbk-section-help">When scheduled backups run, and what they include. The server cron checker below must also be installed.</span>
      </summary>
      <div class="zbk-body">
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-schedule-enabled">Scheduled backups</label>
            <span class="zbk-help">Off means backups only run when you create one by hand.</span>
          </div>
          <div class="zbk-field">
            <div class="checkbox">
              <label><input type="checkbox" id="zbk-schedule-enabled" name="schedule_enabled" value="1"
                <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_ENABLED', '0') === '1' ? 'checked' : ''; ?>>
                Scheduled backups enabled</label>
            </div>
          </div>
        </div>
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-frequency">Frequency</label>
            <span class="zbk-help">Daily, or weekly on the weekday below.</span>
          </div>
          <div class="zbk-field">
            <select id="zbk-frequency" name="frequency" class="form-control">
              <option value="daily" <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_FREQUENCY', 'daily') === 'daily' ? 'selected' : ''; ?>>Daily</option>
              <option value="weekly" <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_FREQUENCY', 'daily') === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
            </select>
          </div>
        </div>
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-weekday">Weekday (weekly)</label>
            <span class="zbk-help">Only used when frequency is weekly.</span>
          </div>
          <div class="zbk-field">
            <select id="zbk-weekday" name="weekday" class="form-control">
              <?php foreach ($weekdays as $i => $day) : ?>
                <option value="<?php echo $i; ?>"
                  <?php echo (int)ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_WEEKDAY', '0') === $i ? 'selected' : ''; ?>>
                  <?php echo $day; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-time">Time</label>
            <span class="zbk-help">Time of day the scheduled backup becomes due, in the timezone below.</span>
          </div>
          <div class="zbk-field">
            <input type="time" id="zbk-time" name="time" class="form-control"
              value="<?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_TIME', '02:30')); ?>">
          </div>
        </div>
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-schedule-type">Type</label>
            <span class="zbk-help">What the scheduled backup includes.</span>
          </div>
          <div class="zbk-field">
            <select id="zbk-schedule-type" name="schedule_type" class="form-control">
              <?php foreach (ZenxBackupManager::TYPES as $t) : ?>
                <option value="<?php echo $t; ?>"
                  <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_TYPE', 'full') === $t ? 'selected' : ''; ?>>
                  <?php echo ucfirst($t); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-schedule-images">Images / media</label>
            <span class="zbk-help">Including images makes scheduled archives much larger.</span>
          </div>
          <div class="zbk-field">
            <div class="checkbox">
              <label><input type="checkbox" id="zbk-schedule-images" name="schedule_images" value="1"
                <?php echo ZenxBackupManager::setting('JNS_BACKUP_SCHEDULE_IMAGES', '1') === '1' ? 'checked' : ''; ?>>
                Include images</label>
            </div>
          </div>
        </div>
      </div>
    </details>

    <details class="zbk-section zbk-set-section" open>
      <summary>
        <span class="zbk-section-title">Retention</span>
        <span class="zbk-badge">Keep <?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_RETENTION_COUNT', '7')); ?></span>
        <span class="zbk-section-help">Old backups are pruned after a new one finishes. The newest kept backups are never deleted.</span>
      </summary>
      <div class="zbk-body">
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-retention-count">Keep newest</label>
            <span class="zbk-help">This many of the newest backups are always kept.</span>
          </div>
          <div class="zbk-field">
            <input type="number" id="zbk-retention-count" name="retention_count" min="1" max="365" class="form-control"
              value="<?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_RETENTION_COUNT', '7')); ?>">
            <span class="zbk-help">backups</span>
          </div>
        </div>
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-retention-days">Delete older than</label>
            <span class="zbk-help">Days. 0 = count only; newest kept are never deleted.</span>
          </div>
          <div class="zbk-field">
            <input type="number" id="zbk-retention-days" name="retention_days" min="0" max="3650" class="form-control"
              value="<?php echo zenx_bk_e(ZenxBackupManager::setting('JNS_BACKUP_RETENTION_DAYS', '30')); ?>">
            <span class="zbk-help">days</span>
          </div>
        </div>
      </div>
    </details>

    <details class="zbk-section zbk-set-section" open>
      <summary>
        <span class="zbk-section-title">Timezone &amp; cron</span>
        <span class="zbk-section-help">The schedule runs in this timezone, and needs the cron entry on the server.</span>
      </summary>
      <div class="zbk-body">
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label for="zbk-timezone">Timezone</label>
            <span class="zbk-help">For example America/New_York. An unrecognized timezone falls back when saved.</span>
          </div>
          <div class="zbk-field">
            <input type="text" id="zbk-timezone" name="timezone" class="form-control"
              value="<?php echo zenx_bk_e(ZenxBackupManager::timezone()); ?>">
          </div>
        </div>
        <div class="zbk-row zbk-set-row">
          <div class="zbk-label">
            <label>Cron entry</label>
            <span class="zbk-help">Scheduled backups need this cron entry on the server (checks every 15 minutes, runs only when due). Update the version folder in the path after upgrading the plugin.</span>
          </div>
          <div class="zbk-field">
            <div class="zbk-note"><code><?php echo zenx_bk_e($cronLine); ?></code></div>
          </div>
        </div>
      </div>
    </details>

    <div class="zbk-savebar" id="zbk-savebar">
      <span class="zbk-dirty" id="zbk-dirty">No unsaved changes</span>
      <button type="submit" class="btn btn-primary">Save settings</button>
    </div>
  </form>

<?php endif; ?>

</div>
<script>
(function () {
  // Backups search: filter table rows by text.
  var backupSearch = document.getElementById('zbk-backup-search');
  if (backupSearch) {
    var rows = document.querySelectorAll('#zbk-backup-table tbody tr');
    var count = document.getElementById('zbk-backup-count');
    var none = document.getElementById('zbk-backup-none');
    backupSearch.addEventListener('input', function () {
      var q = backupSearch.value.trim().toLowerCase();
      var shown = 0;
      rows.forEach(function (row) {
        var match = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
        row.style.display = match ? '' : 'none';
        if (match) { shown++; }
      });
      if (count) {
        count.textContent = shown + ' of ' + rows.length + ' backup' + (rows.length === 1 ? '' : 's');
      }
      if (none) { none.style.display = shown === 0 ? '' : 'none'; }
    });
  }

  // Settings search + expand/collapse + unsaved warning.
  var form = document.getElementById('zbk-settings-form');
  if (!form) { return; }
  var sections = form.querySelectorAll('.zbk-set-section');
  var expand = document.getElementById('zbk-expand');
  var collapse = document.getElementById('zbk-collapse');
  if (expand) {
    expand.addEventListener('click', function () {
      sections.forEach(function (s) { s.open = true; });
    });
  }
  if (collapse) {
    collapse.addEventListener('click', function () {
      sections.forEach(function (s) { s.open = false; });
    });
  }
  var search = document.getElementById('zbk-settings-search');
  var setCount = document.getElementById('zbk-settings-count');
  function updateCount(shown, total) {
    if (setCount) {
      setCount.textContent = shown === total
        ? total + ' settings'
        : shown + ' of ' + total + ' settings';
    }
  }
  var allRows = form.querySelectorAll('.zbk-set-row');
  updateCount(allRows.length, allRows.length);
  if (search) {
    search.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); }
    });
    search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      var shown = 0;
      sections.forEach(function (section) {
        var sectionShown = 0;
        section.querySelectorAll('.zbk-set-row').forEach(function (row) {
          var match = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
          row.style.display = match ? '' : 'none';
          if (match) { shown++; sectionShown++; }
        });
        section.style.display = sectionShown > 0 ? '' : 'none';
        if (q !== '' && sectionShown > 0) { section.open = true; }
      });
      updateCount(shown, allRows.length);
    });
  }

  var dirty = false;
  var savebar = document.getElementById('zbk-savebar');
  var dirtyText = document.getElementById('zbk-dirty');
  function markDirty(e) {
    if (e && e.target && e.target.id === 'zbk-settings-search') { return; }
    if (dirty) { return; }
    dirty = true;
    if (savebar) { savebar.classList.add('zbk-dirty-on'); }
    if (dirtyText) { dirtyText.textContent = 'Unsaved changes'; }
  }
  form.addEventListener('input', markDirty);
  form.addEventListener('change', markDirty);
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (e) {
    if (!dirty) { return; }
    e.preventDefault();
    e.returnValue = '';
  });
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
