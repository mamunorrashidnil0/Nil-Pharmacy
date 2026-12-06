<?php
// Automatic database backup. Point "backup folder" at a folder inside Google Drive for desktop
// (e.g. G:\My Drive\Nil Pharmacy Backup) and Google Drive uploads every new backup to the cloud.

/** Something that changes whenever data changes, so we only back up when needed. */
function backup_signature(): string
{
    $parts = [];
    foreach (['activity_log', 'sales', 'sale_returns', 'purchases', 'supplier_payments', 'stock_adjustments', 'customers', 'medicines', 'medicine_batches', 'users', 'suppliers', 'medicine_requests'] as $t) {
        try { $parts[] = db()->query("SELECT CONCAT(COUNT(*), ':', COALESCE(MAX(id), 0)) FROM `$t`")->fetchColumn(); }
        catch (PDOException $e) { $parts[] = '-'; } // table not created yet (upgrade script not run)
    }
    $parts[] = md5(json_encode(db()->query("SELECT `key`, `value` FROM settings WHERE `key` NOT LIKE 'last\\_backup%' ORDER BY `key`")->fetchAll()));
    return md5(implode('|', $parts));
}

/** Writes a full SQL dump (structure + data) to $file. Restorable with phpMyAdmin > Import. */
function dump_database(string $file): void
{
    $pdo = db();
    $fh = fopen($file, 'wb');
    if (!$fh) throw new RuntimeException('Cannot write backup file.');
    fwrite($fh, "-- Nil Pharmacy backup\n-- Created: " . date('Y-m-d H:i:s') . "\n-- Restore: phpMyAdmin > Import > choose this file > Go\n\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nCREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nUSE `" . DB_NAME . "`;\n\n");
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        fwrite($fh, "DROP TABLE IF EXISTS `$t`;\n$create;\n\n");
        $rows = $pdo->query("SELECT * FROM `$t`", PDO::FETCH_NUM);
        $batch = [];
        foreach ($rows as $r) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
            if (count($batch) >= 200) { fwrite($fh, "INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
        }
        if ($batch) fwrite($fh, "INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n");
        fwrite($fh, "\n");
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n-- End of backup\n");
    fclose($fh);
}

function save_setting(string $k, string $v): void
{
    db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')->execute([$k, $v]);
}

/** Copies new/changed staff photos, NID images and favicon next to the SQL files. */
function mirror_uploads(string $dest): void
{
    $src = realpath(__DIR__ . '/../uploads');
    if (!$src) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || $f->getFilename() === '.htaccess') continue;
        $rel = substr($f->getPathname(), strlen($src) + 1);
        $to = $dest . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $rel;
        if (is_file($to) && filesize($to) === $f->getSize()) continue;
        if (!is_dir(dirname($to))) @mkdir(dirname($to), 0775, true);
        @copy($f->getPathname(), $to);
    }
}

/**
 * Makes a backup now. Saves into the app's own backups/ folder and, if set, the backup folder
 * (Google Drive). Keeps the newest N files. Returns the file name.
 */
function run_backup(string $reason = 'manual'): string
{
    $lock = fopen(__DIR__ . '/../backups/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('A backup is already in progress. Please try again in a moment.');
    try {
        $sig = backup_signature();
        $name = 'nil_pharmacy_' . date('Y-m-d_H-i-s') . '.sql';
        $local = __DIR__ . '/../backups/' . $name;
        dump_database($local . '.part');
        rename($local . '.part', $local);
        $keep = max(3, (int)setting('backup_keep', '30'));
        $dirs = [__DIR__ . '/../backups'];
        $dest = rtrim(setting('backup_dir'), "\\/ ");
        $err = '';
        if ($dest !== '') {
            if (!is_dir($dest) && !@mkdir($dest, 0775, true)) {
                $err = "The backup folder is not available: $dest. Please make sure Google Drive for desktop is running. The backup has been saved in the application and will be copied again automatically.";
            } elseif (!@copy($local, $dest . DIRECTORY_SEPARATOR . $name . '.part') || !@rename($dest . DIRECTORY_SEPARATOR . $name . '.part', $dest . DIRECTORY_SEPARATOR . $name)) {
                $err = "The application does not have permission to write to the backup folder: $dest. The backup has been saved in the application and will be copied again automatically.";
            } else {
                $dirs[] = $dest;
                mirror_uploads($dest);
            }
        }
        foreach ($dirs as $d) {
            $files = glob($d . DIRECTORY_SEPARATOR . 'nil_pharmacy_*.sql') ?: [];
            rsort($files);
            foreach (array_slice($files, $keep) as $old) @unlink($old);
        }
        save_setting('last_backup_at', date('Y-m-d H:i:s'));
        save_setting('last_backup_sig', $err !== '' ? '' : $sig);  // folder not reachable: try again later even if nothing changed
        save_setting('last_backup_file', $name);
        save_setting('last_backup_error', $err);
        db()->prepare('INSERT INTO activity_log (user_id, action, details, ip) VALUES (?, ?, ?, ?)')
            ->execute([$_SESSION['user_id'] ?? null, 'backup', "Backup ($reason): $name" . ($err ? " - $err" : ''), $_SERVER['REMOTE_ADDR'] ?? null]);
        return $name;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Called after each page: backs up when enabled, the interval has passed and data has changed. */
function maybe_auto_backup(): void
{
    try {
        if (setting('backup_enabled', '0', true) !== '1') return;
        $interval = max(1, (int)setting('backup_interval_minutes', '30')) * 60;
        $last = strtotime(setting('last_backup_at') ?: '2000-01-01');
        if (time() - $last < $interval) return;
        if (backup_signature() === setting('last_backup_sig')) return;
        run_backup('auto');
    } catch (Throwable $e) {
        try { save_setting('last_backup_error', 'Auto backup failed: ' . $e->getMessage()); } catch (Throwable $e2) {}
    }
}
