<?php
declare(strict_types=1);

function projectConfig(): array
{
    $file = __DIR__ . '/../config/local.php';
    if (!is_file($file)) {
        throw new RuntimeException('Copy config/example.php to config/local.php and edit the settings.');
    }

    return require $file;
}
