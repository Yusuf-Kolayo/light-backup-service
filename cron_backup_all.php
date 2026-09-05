<?php




set_time_limit(0);
ini_set('memory_limit', '500M');
date_default_timezone_set('Africa/Lagos');
require __DIR__ . '/vendor/autoload.php';

use Spatie\DbDumper\Databases\MySql;

loadEnvFile(__DIR__ . '/.env');

define('RCLONE_REMOTE', envValue('BACKUP_RCLONE_REMOTE', envValue('RCLONE_REMOTE', 'mega')));
define('RCLONE_TARGET_DIR', envValue('BACKUP_RCLONE_TARGET_DIR', envValue('RCLONE_BACKUP_DIR', 'backups')));
define('RCLONE_BINARY', envValue('BACKUP_RCLONE_BINARY', envValue('RCLONE_BINARY', '/usr/bin/rclone')));
define('RCLONE_CONFIG_PATH', resolveProjectPath(envValue('BACKUP_RCLONE_CONFIG_PATH', envValue('RCLONE_CONFIG_PATH', 'rclone.conf'))));
define('RCLONE_TIMEOUT_BINARY', envValue('BACKUP_RCLONE_TIMEOUT_BINARY', '/usr/bin/timeout'));
define('RCLONE_TIMEOUT_SECONDS', envValue('BACKUP_RCLONE_TIMEOUT_SECONDS', '300'));
define('SQL_DIR', resolveProjectPath(envValue('SQL_DIR_PATH', 'sql_files')));

ensureDirectoryExists(SQL_DIR);
$connections = buildConnectionsFromEnv();

#region debug-point backup-startup
register_shutdown_function(static function (): void {
    $lastError = error_get_last();
    $message = $lastError === null
        ? 'none'
        : ($lastError['message'] . ' in ' . $lastError['file'] . ':' . $lastError['line']);

    echo "[debug] shutdown peak_memory=" . memory_get_peak_usage(true) . " last_error=" . $message . PHP_EOL;
});

echo "[debug] startup connections=" . count($connections)
    . " sql_dir=" . SQL_DIR
    . " rclone_remote=" . RCLONE_REMOTE
    . " rclone_target_dir=" . RCLONE_TARGET_DIR
    . PHP_EOL;
#endregion

foreach ($connections as $name => $connection) {
    $sqlFilename = SQL_DIR . '/' . $name . '_backups_.sql';
    $gzFilename = $sqlFilename . '.gz';

    try {
        #region debug-point iteration-start
        echo "[debug] begin name=$name memory=" . memory_get_usage(true) . PHP_EOL;
        #endregion

        #region debug-point dump-start
        echo "[debug] dump-start name=$name db=" . $connection['database'] . " host=" . $connection['host'] . PHP_EOL;
        #endregion
        MySql::create()
            ->setDbName($connection['database'])
            ->setUserName($connection['username'])
            ->setPassword($connection['password'])
            ->setHost($connection['host'])
            ->dumpToFile($sqlFilename);

        #region debug-point dump-finished
        $dumpSize = file_exists($sqlFilename) ? filesize($sqlFilename) : 0;
        echo "[debug] dump-finished name=$name bytes=$dumpSize memory=" . memory_get_usage(true) . PHP_EOL;
        #endregion

        echo "Database $name dumped successfully." . PHP_EOL;

        #region debug-point gzip-start
        $srcFile = fopen($sqlFilename, 'rb');
        if ($srcFile === false) {
            throw new RuntimeException("Failed to open dump file for $name.");
        }

        $gzFile = gzopen($gzFilename, 'wb9');
        if ($gzFile === false) {
            fclose($srcFile);
            throw new RuntimeException("Failed to create gzip file for $name.");
        }

        $chunkSize = 1024 * 1024; // 1 MB chunks
        while (!feof($srcFile)) {
            $chunk = fread($srcFile, $chunkSize);
            if ($chunk === false) {
                fclose($srcFile);
                gzclose($gzFile);
                throw new RuntimeException("Failed to read dump file for $name.");
            }
            gzwrite($gzFile, $chunk);
        }

        fclose($srcFile);
        gzclose($gzFile);
        echo "[debug] gzip-finished name=$name gz_bytes=" . (file_exists($gzFilename) ? filesize($gzFilename) : 0) . " memory=" . memory_get_usage(true) . PHP_EOL;
        #endregion

        echo "SQL file compressed for $name." . PHP_EOL;

        $remotePath = RCLONE_REMOTE . ':' . RCLONE_TARGET_DIR . '/' . basename($gzFilename);
        $command = buildUploadCommand($gzFilename, $remotePath);

        #region debug-point upload-start
        echo "[debug] upload-start name=$name target=$remotePath command=" . $command . PHP_EOL;
        #endregion
        $outputLines = [];
        $exitCode = 0;
        $uploadStartedAt = microtime(true);
        exec($command, $outputLines, $exitCode);
        $uploadDuration = round(microtime(true) - $uploadStartedAt, 3);
        $output = implode(PHP_EOL, $outputLines);
        echo "[debug] upload-finished name=$name exit_code=$exitCode duration_seconds=$uploadDuration output_lines=" . count($outputLines) . PHP_EOL;

        if ($exitCode === 0) {
            echo "Compressed backup for $name uploaded to MEGA successfully." . PHP_EOL;
        } elseif ($exitCode === 124) {
            echo "Upload timed out for $name after " . RCLONE_TIMEOUT_SECONDS . " seconds." . PHP_EOL;
            if ($output !== '') {
                echo "Timeout output for $name: " . $output . PHP_EOL;
            }
        } else {
            echo "Error uploading $name to MEGA (Exit Code $exitCode): " . $output . PHP_EOL;
        }

        #region debug-point cleanup-start
        echo "[debug] cleanup-start name=$name" . PHP_EOL;
        #endregion
        if (file_exists($sqlFilename)) {
            unlink($sqlFilename);
        }

        if (file_exists($gzFilename)) {
            unlink($gzFilename);
        }

        echo "Temporary files for $name deleted." . PHP_EOL;
        echo "[debug] cleanup-finished name=$name memory=" . memory_get_usage(true) . PHP_EOL;
    } catch (Exception $e) {
        echo "[debug] exception name=$name class=" . get_class($e) . PHP_EOL;
        echo "An error occurred with $name: " . $e->getMessage() . PHP_EOL;
    }
}

function loadEnvFile(string $path): void
{
    if (!file_exists($path)) {
        throw new RuntimeException("Missing .env file at $path");
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        throw new RuntimeException("Unable to read .env file at $path");
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || $trimmed[0] === '#') {
            continue;
        }

        $parts = explode('=', $trimmed, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $key = trim($parts[0]);
        $value = trim($parts[1]);

        if ($value !== '' && (
            ($value[0] === '"' && substr($value, -1) === '"') ||
            ($value[0] === "'" && substr($value, -1) === "'")
        )) {
            $quote = $value[0];
            $value = substr($value, 1, -1);
            if ($quote === '"') {
                $value = stripcslashes($value);
            } else {
                $value = str_replace("\'", "'", $value);
            }
        }

        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

function envValue(string $key, ?string $default = null): string
{
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        if ($default !== null) {
            return $default;
        }

        throw new RuntimeException("Required environment variable $key is missing.");
    }

    return (string) $value;
}

function ensureDirectoryExists(string $path): void
{
    if (!file_exists($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
        throw new RuntimeException("Failed to create directory at $path");
    }
}

function resolveProjectPath(string $path): string
{
    if ($path === '') {
        throw new RuntimeException('Resolved path cannot be empty.');
    }

    if ($path[0] === '/' || preg_match('/^[A-Za-z]:[\\\/]/', $path) === 1) {
        return $path;
    }

    return __DIR__ . '/' . ltrim($path, '/');
}

function buildConnectionsFromEnv(): array
{
    $rawNames = explode(',', envValue('BACKUP_CONNECTIONS'));
    $names = array_filter(array_map('trim', $rawNames));

    if ($names === []) {
        throw new RuntimeException('BACKUP_CONNECTIONS must define at least one connection.');
    }

    $connections = [];

    foreach ($names as $name) {
        $prefix = connectionPrefix($name);
        $connections[$name] = [
            'label' => envValue("DB_{$prefix}_LABEL", $name),
            'host' => envValue("DB_{$prefix}_HOST", 'localhost'),
            'username' => envValue("DB_{$prefix}_USERNAME"),
            'password' => envValue("DB_{$prefix}_PASSWORD"),
            'database' => envValue("DB_{$prefix}_DATABASE"),
        ];
    }

    return $connections;
}

function connectionPrefix(string $name): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $name));
}

function buildUploadCommand(string $gzFilename, string $remotePath): string
{
    $rcloneCommand = escapeshellarg(RCLONE_BINARY)
        . ' --config ' . escapeshellarg(RCLONE_CONFIG_PATH)
        . ' copy ' . escapeshellarg($gzFilename)
        . ' ' . escapeshellarg($remotePath)
        . ' 2>&1';

    if (is_executable(RCLONE_TIMEOUT_BINARY)) {
        return escapeshellarg(RCLONE_TIMEOUT_BINARY)
            . ' --preserve-status '
            . escapeshellarg(RCLONE_TIMEOUT_SECONDS)
            . ' '
            . $rcloneCommand;
    }

    return $rcloneCommand;
}
