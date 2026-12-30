<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Backup engine.
 *
 * Backups are .tar.gz archives stored OUTSIDE the web root
 * (<site>/private/zenx-backups when that folder exists, otherwise
 * <site>/zenx-backups). They are never web-accessible; the admin page
 * streams downloads after admin login + CSRF token check.
 *
 * Archive contents:
 *   backup-info.json   metadata (date, type, database name, sha256 of sql)
 *   database.sql       mysqldump output (full + database types)
 *   site/...           store files (full + files types), cache/logs excluded
 */
class ZenxBackupManager
{
    public const TYPES = ['full', 'database', 'files'];

    private static $settingsCache = null;

    public static function webRoot(): string
    {
        if (defined('DIR_FS_CATALOG')) {
            return rtrim(DIR_FS_CATALOG, '/') . '/';
        }
        // admin/includes/classes -> web root is 7 levels up in zc_plugins layout:
        // classes/includes/admin/v1.0.0/ZenxBackup/zc_plugins/<web>
        return dirname(__DIR__, 7) . '/';
    }

    public static function backupDir(): string
    {
        $site = dirname(rtrim(self::webRoot(), '/'));
        $private = $site . '/private';
        $base = is_dir($private) ? $private . '/zenx-backups' : $site . '/zenx-backups';
        return $base;
    }

    public static function ensureDir(): string
    {
        $dir = self::backupDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir)) {
            @chmod($dir, 0700);
            // Belt and braces if a host ever maps this folder into the web root.
            if (!file_exists($dir . '/.htaccess')) {
                @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
            }
            if (!file_exists($dir . '/index.html')) {
                @file_put_contents($dir . '/index.html', '');
            }
        }
        return $dir;
    }

    /** Settings: constants in admin, configuration table from CLI. */
    public static function setting(string $key, string $default = ''): string
    {
        if (defined($key)) {
            return (string)constant($key);
        }
        if (self::$settingsCache === null) {
            self::$settingsCache = [];
            if (defined('DB_SERVER') && class_exists('mysqli')) {
                $m = @new mysqli(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE);
                if (!$m->connect_errno) {
                    $prefix = defined('DB_PREFIX') ? DB_PREFIX : '';
                    $r = $m->query("SELECT configuration_key, configuration_value FROM {$prefix}configuration"
                        . " WHERE configuration_key LIKE 'JNS_BACKUP_%'");
                    if ($r) {
                        while ($row = $r->fetch_assoc()) {
                            self::$settingsCache[$row['configuration_key']] = (string)$row['configuration_value'];
                        }
                    }
                    $m->close();
                }
            }
        }
        return self::$settingsCache[$key] ?? $default;
    }

    public static function timezone(): string
    {
        $tz = self::setting('JNS_BACKUP_TIMEZONE', 'America/New_York');
        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'America/New_York';
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::timezone()));
    }

    public static function status(): array
    {
        $file = self::backupDir() . '/.status.json';
        if (is_file($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data)) {
                return $data;
            }
        }
        return ['state' => 'idle'];
    }

    private static function writeStatus(array $status): void
    {
        $dir = self::ensureDir();
        @file_put_contents($dir . '/.status.json', json_encode($status, JSON_PRETTY_PRINT));
    }

    public static function isRunning(): bool
    {
        $s = self::status();
        if (($s['state'] ?? '') !== 'running') {
            return false;
        }
        // Stale lock guard: a run older than 6 hours is treated as dead.
        $started = strtotime((string)($s['started'] ?? '')) ?: 0;
        return $started > time() - 6 * 3600;
    }

    /** @return array<int,array{name:string,size:int,mtime:int,type:string,sha256:?string}> newest first */
    public static function listBackups(): array
    {
        $dir = self::backupDir();
        $out = [];
        foreach (glob($dir . '/zenx-backup-*.tar.gz') ?: [] as $path) {
            $name = basename($path);
            $type = 'full';
            if (preg_match('/-(full|database|files)\.tar\.gz$/', $name, $mm)) {
                $type = $mm[1];
            }
            $sha = null;
            if (is_file($path . '.sha256')) {
                $parts = preg_split('/\s+/', trim((string)@file_get_contents($path . '.sha256')));
                $sha = $parts[0] ?? null;
            }
            $out[] = [
                'name' => $name,
                'size' => (int)@filesize($path),
                'mtime' => (int)@filemtime($path),
                'type' => $type,
                'sha256' => $sha,
            ];
        }
        usort($out, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        return $out;
    }

    public static function validName(string $name): bool
    {
        return (bool)preg_match('/^zenx-backup-\d{8}-\d{6}-(full|database|files)\.tar\.gz$/', $name);
    }

    public static function deleteBackup(string $name): bool
    {
        if (!self::validName($name)) {
            return false;
        }
        $path = self::backupDir() . '/' . $name;
        $ok = is_file($path) && @unlink($path);
        @unlink($path . '.sha256');
        return $ok;
    }

    /**
     * Retention: always keep the newest $keepCount backups; delete older
     * ones once they are also older than $keepDays (0 days = count only).
     * Returns names deleted.
     */
    public static function prune(?int $keepCount = null, ?int $keepDays = null): array
    {
        $keepCount = $keepCount ?? max(1, (int)self::setting('JNS_BACKUP_RETENTION_COUNT', '7'));
        $keepDays = $keepDays ?? max(0, (int)self::setting('JNS_BACKUP_RETENTION_DAYS', '30'));
        $deleted = [];
        $backups = self::listBackups();
        foreach ($backups as $i => $b) {
            if ($i < $keepCount) {
                continue;
            }
            if ($keepDays > 0 && $b['mtime'] > time() - $keepDays * 86400) {
                continue;
            }
            if (self::deleteBackup($b['name'])) {
                $deleted[] = $b['name'];
            }
        }
        return $deleted;
    }

    /**
     * Create a backup synchronously (CLI / cron). Admin page launches this
     * in the background via zenx_backup_cron.php --run.
     * Returns [name, size, sha256].
     */
    public static function create(string $type, bool $includeImages, string $label = 'manual'): array
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Unknown backup type: ' . $type);
        }
        $dir = self::ensureDir();
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new RuntimeException('Backup folder is not writable: ' . $dir);
        }
        $lock = @fopen($dir . '/.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another backup is already running.');
        }
        $started = self::now();
        $stamp = $started->format('Ymd-His');
        $name = "zenx-backup-{$stamp}-{$type}.tar.gz";
        // Avoid clobbering a same-second backup.
        $n = 1;
        while (file_exists($dir . '/' . $name)) {
            $stamp = $started->modify("+{$n} seconds")->format('Ymd-His');
            $name = "zenx-backup-{$stamp}-{$type}.tar.gz";
            $n++;
        }
        $tmpDir = $dir . '/.tmp-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $part = $dir . '/' . $name . '.part';
        self::writeStatus([
            'state' => 'running', 'type' => $type, 'label' => $label,
            'started' => $started->format('Y-m-d H:i:s T'), 'file' => $name,
        ]);
        try {
            if (!@mkdir($tmpDir, 0700, true)) {
                throw new RuntimeException('Could not create temp folder.');
            }
            $info = [
                'created' => $started->format('Y-m-d H:i:s T'),
                'type' => $type,
                'label' => $label,
                'include_images' => $includeImages,
                'database' => defined('DB_DATABASE') ? DB_DATABASE : '',
                'site' => defined('HTTP_SERVER') ? HTTP_SERVER : '',
                'tool' => 'zenX Backup v1.0.0',
            ];
            if ($type !== 'files') {
                self::dumpDatabase($tmpDir . '/database.sql');
                $info['database_sql_bytes'] = (int)filesize($tmpDir . '/database.sql');
                $info['database_sql_sha256'] = hash_file('sha256', $tmpDir . '/database.sql');
            }
            file_put_contents($tmpDir . '/backup-info.json',
                json_encode($info, JSON_PRETTY_PRINT) . "\n");

            $tar = self::findBinary(['tar', '/bin/tar', '/usr/bin/tar']);
            $cmd = [$tar, '-czf', $part];
            if ($type !== 'files') {
                $cmd = array_merge($cmd, ['-C', $tmpDir, 'database.sql']);
            }
            $cmd = array_merge($cmd, ['-C', $tmpDir, 'backup-info.json']);
            if ($type !== 'database') {
                $web = rtrim(self::webRoot(), '/');
                $excludes = [
                    '--exclude=./cache/*', '--exclude=./logs/*',
                    '--exclude=./bmz_cache/*', '--exclude=./pub/*',
                    '--exclude=./*.part',
                ];
                if (!$includeImages) {
                    $excludes[] = '--exclude=./images/*';
                    $excludes[] = '--exclude=./media/*';
                }
                // Never back up other backups if storage ever sits in web root.
                $excludes[] = '--exclude=./zenx-backups';
                $cmd = array_merge($cmd, $excludes,
                    ['--transform', 's,^\./,site/,', '-C', $web, '.']);
            }
            self::runCommand($cmd);
            if (!is_file($part) || filesize($part) < 1024) {
                throw new RuntimeException('Archive was not created or is too small.');
            }
            // Verify gzip integrity before publishing the backup.
            self::runCommand([self::findBinary(['gzip', '/bin/gzip', '/usr/bin/gzip']), '-t', $part]);
            rename($part, $dir . '/' . $name);
            @chmod($dir . '/' . $name, 0600);
            $sha = hash_file('sha256', $dir . '/' . $name);
            file_put_contents($dir . '/' . $name . '.sha256', $sha . '  ' . $name . "\n");
            @chmod($dir . '/' . $name . '.sha256', 0600);
            $pruned = self::prune();
            $result = [
                'name' => $name,
                'size' => (int)filesize($dir . '/' . $name),
                'sha256' => $sha,
                'pruned' => $pruned,
            ];
            self::writeStatus([
                'state' => 'done', 'type' => $type, 'label' => $label,
                'started' => $started->format('Y-m-d H:i:s T'),
                'finished' => self::now()->format('Y-m-d H:i:s T'),
                'file' => $name, 'size' => $result['size'], 'sha256' => $sha,
            ]);
            return $result;
        } catch (Throwable $e) {
            @unlink($part);
            self::writeStatus([
                'state' => 'error', 'type' => $type, 'label' => $label,
                'started' => $started->format('Y-m-d H:i:s T'),
                'finished' => self::now()->format('Y-m-d H:i:s T'),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            self::removeTree($tmpDir);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function dumpDatabase(string $target): void
    {
        foreach (['DB_SERVER', 'DB_SERVER_USERNAME', 'DB_SERVER_PASSWORD', 'DB_DATABASE'] as $c) {
            if (!defined($c)) {
                throw new RuntimeException('Database constant missing: ' . $c);
            }
        }
        $mysqldump = self::findBinary(['mysqldump', '/usr/bin/mysqldump']);
        $cmd = [
            $mysqldump,
            '--host=' . DB_SERVER,
            '--user=' . DB_SERVER_USERNAME,
            '--single-transaction', '--quick',
            // No --routines/--events: shared-hosting DB users often lack
            // SHOW CREATE PROCEDURE privilege and the whole dump fails.
            '--triggers', '--skip-routines', '--skip-events',
            '--default-character-set=utf8mb4',
            '--result-file=' . $target,
            DB_DATABASE,
        ];
        // Password via environment, never on the command line.
        self::runCommand($cmd, ['MYSQL_PWD' => DB_SERVER_PASSWORD]);
        if (!is_file($target) || filesize($target) < 1024) {
            throw new RuntimeException('Database dump failed or is too small.');
        }
        $head = (string)@file_get_contents($target, false, null, 0, 65536);
        if (strpos($head, 'CREATE TABLE') === false && strpos($head, 'Dump') === false) {
            throw new RuntimeException('Database dump does not look like a SQL dump.');
        }
    }

    private static function findBinary(array $candidates): string
    {
        foreach ($candidates as $c) {
            if ($c[0] === '/' && is_executable($c)) {
                return $c;
            }
        }
        foreach ($candidates as $c) {
            if ($c[0] !== '/') {
                $out = [];
                $rc = 1;
                @exec('command -v ' . escapeshellarg($c) . ' 2>/dev/null', $out, $rc);
                if ($rc === 0 && !empty($out[0])) {
                    return trim($out[0]);
                }
            }
        }
        throw new RuntimeException('Required program not found: ' . $candidates[0]);
    }

    private static function runCommand(array $cmd, array $env = []): void
    {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $fullEnv = array_merge(getenv() ?: [], $env);
        $proc = proc_open($cmd, $descriptors, $pipes, null, $fullEnv);
        if (!is_resource($proc)) {
            throw new RuntimeException('Could not start: ' . $cmd[0]);
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0) {
            $msg = trim((string)$stderr) ?: trim((string)$stdout);
            // Never leak a password that a tool might echo back.
            if (defined('DB_SERVER_PASSWORD') && DB_SERVER_PASSWORD !== '') {
                $msg = str_replace(DB_SERVER_PASSWORD, '***', $msg);
            }
            throw new RuntimeException(basename($cmd[0]) . ' failed (exit ' . $rc . '): '
                . substr($msg, 0, 500));
        }
    }

    private static function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? self::removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /** Is a scheduled backup due right now? Returns settings or null. */
    public static function scheduledDue(): ?array
    {
        if (self::setting('JNS_BACKUP_SCHEDULE_ENABLED', '0') !== '1') {
            return null;
        }
        $tz = new DateTimeZone(self::timezone());
        $now = new DateTimeImmutable('now', $tz);
        $time = self::setting('JNS_BACKUP_SCHEDULE_TIME', '02:30');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $time = '02:30';
        }
        [$h, $m] = array_map('intval', explode(':', $time));
        $dueToday = $now->setTime($h, $m);
        if ($now < $dueToday) {
            return null;
        }
        $frequency = self::setting('JNS_BACKUP_SCHEDULE_FREQUENCY', 'daily');
        if ($frequency === 'weekly') {
            $weekday = max(0, min(6, (int)self::setting('JNS_BACKUP_SCHEDULE_WEEKDAY', '0')));
            if ((int)$now->format('w') !== $weekday) {
                return null;
            }
        }
        $stateFile = self::backupDir() . '/.last-scheduled';
        $last = is_file($stateFile) ? trim((string)@file_get_contents($stateFile)) : '';
        if ($last === $now->format('Y-m-d')) {
            return null;
        }
        return [
            'type' => in_array(self::setting('JNS_BACKUP_SCHEDULE_TYPE', 'full'), self::TYPES, true)
                ? self::setting('JNS_BACKUP_SCHEDULE_TYPE', 'full') : 'full',
            'include_images' => self::setting('JNS_BACKUP_SCHEDULE_IMAGES', '1') === '1',
            'date' => $now->format('Y-m-d'),
        ];
    }

    public static function markScheduledDone(string $date): void
    {
        $dir = self::ensureDir();
        @file_put_contents($dir . '/.last-scheduled', $date . "\n");
    }

    public static function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $size = (float)$bytes;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }
        return ($i === 0 ? (string)$bytes : number_format($size, 1)) . ' ' . $units[$i];
    }
}

// Legacy class-name alias so companion plugins/templates that
// still reference the pre-rename name keep working.
if (!class_exists('JnsBackupManager', false)) {
    class_alias('ZenxBackupManager', 'JnsBackupManager');
}
