<?php









set_time_limit(0);
ini_set('memory_limit', '500M');
date_default_timezone_set('Africa/Lagos');
require 'vendor/autoload.php';

use Spatie\DbDumper\Databases\MySql;

const RCLONE_REMOTE = 'mega';
const RCLONE_BACKUP_DIR = 'backups';
define('SQL_DIR', __DIR__ . '/sql_files');

// Ensure the SQL_DIR exists
if (!file_exists(SQL_DIR)) {
    mkdir(SQL_DIR, 0755, true);
}


$connections = [
    'database_1'          => ['db_1', 'localhost', 'user', 'password', 'db_1'],
    'database_2'          => ['db_2', 'localhost', 'user', 'password', 'db_2'],
    'database_3'          => ['db_3', 'localhost', 'user', 'password', 'db_3'],
    // add more here as needed
];


foreach ($connections as $name => $connection) {
    $sqlFilename = SQL_DIR . '/' . $name . '_backups_.sql';
    $gzFilename = $sqlFilename . '.gz';

    try {
        // Dump the database
        MySql::create()
            ->setDbName($connection[4])
            ->setUserName($connection[2])
            ->setPassword($connection[3])
            ->setHost($connection[1])
            ->dumpToFile($sqlFilename);

        echo "Database $name dumped successfully.\n";

        // Compress the SQL file
        $gzFile = gzopen($gzFilename, 'w9');
        gzwrite($gzFile, file_get_contents($sqlFilename));
        gzclose($gzFile);

        echo "SQL file compressed for $name.\n";

        // Upload to MEGA via rclone
        $remotePath = RCLONE_REMOTE . ':' . RCLONE_BACKUP_DIR . '/' . basename($gzFilename);
        
        // Use full path to rclone and explicitly set the config file path
        $rcloneConfig = __DIR__ . '/rclone.conf';
        $command = "/usr/bin/rclone --config " . escapeshellarg($rcloneConfig) . " copy " . escapeshellarg($gzFilename) . " " . escapeshellarg($remotePath) . " 2>&1";
        
        exec($command, $outputArray, $exitCode);
        $output = implode("\n", $outputArray);
        
        // Check if upload succeeded (exit code 0 means success)
        if ($exitCode === 0) {
            echo "Compressed backup for $name uploaded to MEGA successfully.\n";
        } else {
            echo "Error uploading $name to MEGA (Exit Code $exitCode): " . $output . "\n";
        }

        // Clean up
        unlink($sqlFilename);
        unlink($gzFilename);
        echo "Temporary files for $name deleted.\n";

    } catch (Exception $e) {
        echo "An error occurred with $name: " . $e->getMessage() . "\n";
    }
}













