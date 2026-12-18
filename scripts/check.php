<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../app/db.php';

if (!extension_loaded('mysqli')) {
    fwrite(STDERR, "Enable mysqli in the CLI php.ini before running this check.\n");
    exit(1);
}

try {
    $db = db();
    $info = $db->prepare('SELECT VERSION(), @@version_comment, DATABASE()');
    $info->execute();
    $info->bind_result($version, $server, $database);
    $info->fetch();
    $info->close();
    echo "$server $version | $database | {$db->character_set_name()}\n";
    if (stripos($version . $server, 'MariaDB') !== false) {
        fwrite(STDERR, "This connection uses MariaDB. Select the MySQL Server port instead.\n");
        exit(1);
    }

    $checks = require __DIR__ . '/../app/queries/checks.php';
    $failed = 0;
    foreach ($checks as [$label, $expected, $sql]) {
        $statement = $db->prepare($sql);
        $statement->execute();
        $statement->bind_result($actual);
        $found = $statement->fetch();
        $statement->close();

        if ($found && is_numeric($actual) && (float) $actual === (float) $expected) {
            echo "PASS  $label = $actual\n";
        } else {
            $failed++;
            $value = $found ? ($actual ?? 'NULL') : 'no row';
            echo "FAIL  $label = $value (expected $expected)\n";
        }
    }
    exit($failed === 0 ? 0 : 1);
} catch (RuntimeException $error) {
    fwrite(STDERR, "Database check failed. " . $error->getMessage() . "\n");
    exit(1);
}
