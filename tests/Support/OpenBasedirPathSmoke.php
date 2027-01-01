<?php

declare(strict_types=1);

// Run only by OpenBasedirPathChecksTest under a confining open_basedir, never by a public entry point.
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
$project = dirname(__DIR__, 2);
require $project . '/vendor/autoload.php';

new Infrastructure\Backup\PrivateBackupPaths($project . '/public')->canonical($project . '/storage/app');
$launcher = new Infrastructure\Operations\PhpConsoleLauncher('/usr/bin/php', $project, $project . '/storage/app');

echo json_encode([
    'project' => Infrastructure\Backup\PrivateBackupPaths::reachable($project . '/storage'),
    'outside' => Infrastructure\Backup\PrivateBackupPaths::reachable('/usr/bin/php'),
    'root' => Infrastructure\Backup\PrivateBackupPaths::reachable('/'),
    'runner_ready' => $launcher->ready(),
], JSON_THROW_ON_ERROR), PHP_EOL;
