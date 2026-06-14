<?php


set_time_limit(0);
ini_set('memory_limit', '500M');
date_default_timezone_set('Africa/Lagos');
require 'vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use Spatie\DbDumper\Databases\MySql;

const GITHUB_TOKEN = 'your github token';
const GITHUB_OWNER = 'your github username';
const GITHUB_REPO = 'your github repo name';
const SQL_DIR = 'your sql files directory';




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

$client = new Client([
    'base_uri' => 'https://api.github.com/',
    'headers' => [
        'Authorization' => 'token ' . GITHUB_TOKEN,
        'Accept' => 'application/vnd.github.v3+json',
        'User-Agent' => 'PHP Script'
    ]
]);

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

        // Upload to GitHub
        // Get the SHA of the latest commit
        $response = $client->get("repos/" . GITHUB_OWNER . "/" . GITHUB_REPO . "/git/refs/heads/main");
        $sha = json_decode($response->getBody())->object->sha;

        // Create a blob with the compressed file content
        $content = base64_encode(file_get_contents($gzFilename));
        $response = $client->post("repos/" . GITHUB_OWNER . "/" . GITHUB_REPO . "/git/blobs", [
            'json' => [
                'content' => $content,
                'encoding' => 'base64'
            ]
        ]);
        $blobSha = json_decode($response->getBody())->sha;

        // Create a tree
        $response = $client->post("repos/" . GITHUB_OWNER . "/" . GITHUB_REPO . "/git/trees", [
            'json' => [
                'base_tree' => $sha,
                'tree' => [
                    [
                        'path' => basename($gzFilename),
                        'mode' => '100644',
                        'type' => 'blob',
                        'sha' => $blobSha
                    ]
                ]
            ]
        ]);
        $treeSha = json_decode($response->getBody())->sha;

        // Create a commit
        $response = $client->post("repos/" . GITHUB_OWNER . "/" . GITHUB_REPO . "/git/commits", [
            'json' => [
                'message' => "Backup $name " . date('Y-m-d H:i:s'),
                'parents' => [$sha],
                'tree' => $treeSha
            ]
        ]);
        $commitSha = json_decode($response->getBody())->sha;

        // Update the reference
        $client->patch("repos/" . GITHUB_OWNER . "/" . GITHUB_REPO . "/git/refs/heads/main", [
            'json' => ['sha' => $commitSha]
        ]);

        echo "Compressed backup for $name uploaded to GitHub successfully.\n";

        // Clean up
        unlink($sqlFilename);
        unlink($gzFilename);
        echo "Temporary files for $name deleted.\n";

    } catch (Exception $e) {
        echo "An error occurred with $name: " . $e->getMessage() . "\n";
    }
}













