<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

// Reuse one connection throughout the request, including inside transactions.
function db(): mysqli
{
    static $connection = null;
    if ($connection !== null) {
        return $connection;
    }

    $settings = projectConfig()['db'];
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $connection = new mysqli(
        $settings['host'],
        $settings['username'],
        $settings['password'],
        $settings['database'],
        $settings['port']
    );
    $connection->set_charset('utf8mb4');
    return $connection;
}
