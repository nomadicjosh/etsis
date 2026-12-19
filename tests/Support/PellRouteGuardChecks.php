<?php

declare(strict_types=1);

// Separate process, fictional configuration, no institutional database or .env.
// Boots the real application and checks that every Pell and federal exchange route, and only those, is guarded.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$fixture = sys_get_temp_dir() . '/etsis-pell-routes-' . bin2hex(random_bytes(6));
mkdir($fixture);
mkdir($fixture . '/config');
ini_set('session.save_path', $fixture);
foreach (glob($root . '/config/*.php') as $file) {
    copy($file, $fixture . '/config/' . basename($file));
}
foreach (['bootstrap', 'database', 'resources', 'public', 'routes'] as $directory) {
    symlink($root . '/' . $directory, $fixture . '/' . $directory);
}
foreach (
    ['APP_BASE_PATH' => $fixture, 'DB_CONNECTION' => 'sqlite', 'DB_DSN' => 'sqlite::memory:',
    'APP_ENV' => 'testing', 'APP_TIMEZONE' => 'UTC',
    'APP_BASE_URL' => 'https://campus.example.invalid'] as $key => $value
) {
    $_ENV[$key] = $_SERVER[$key] = $value;
}
try {
    chdir($root);
    $app = \Codefy\Framework\Helpers\get_fresh_bootstrap();
    $app->make(Application\Console\Kernel::class)->bootstrap();
    $access = $app->make(\Infrastructure\Security\GateStudentAccess::class);
    if (!new ReflectionProperty($access, 'duties')->getValue($access) instanceof \Application\Aid\PellFeature) {
        throw new RuntimeException('The access gate does not consult the Pell decision.');
    }
    $ledger = $app->make(\Domain\Finance\Service\LedgerControl::class);
    if (!$ledger->sources instanceof \Domain\Aid\Finance\AidSourceLedger) {
        throw new RuntimeException('Recorded Pell and aid postings lost their ledger verification.');
    }
    $pell = 0;
    foreach (new ReflectionProperty($app->router, 'routes')->getValue($app->router) as $route) {
        $guarded = in_array('pell.enabled', $route->getMiddlewares(), true);
        $isPell = preg_match('#^/?(sis|portal/api)/(pell-|federal-exchanges)#', $route->uri) === 1;
        if ($guarded !== $isPell) {
            $problem = $isPell ? 'Unguarded Pell route: ' : 'Guarded non-Pell route: ';
            throw new RuntimeException($problem . $route->uri);
        }
        $pell += $isPell ? 1 : 0;
    }
    if ($pell < 50) {
        throw new RuntimeException('Pell routes were not registered: ' . $pell);
    }
    $kept = ['sis.aid.confirm', 'sis.isir.index', 'portal.aid.packages', 'sis.ui.pell', 'sis.ui.pell.change'];
    foreach ($kept as $name) {
        $app->router->url($name);
    }
    $status = 0;
} catch (Throwable $e) {
    fwrite(STDERR, $e::class . ': ' . $e->getMessage() . "\n");
    $status = 1;
}
// Remove only what this script created; the symlinks point into the repository and are never followed.
foreach (['bootstrap', 'database', 'resources', 'public', 'routes'] as $directory) {
    unlink($fixture . '/' . $directory);
}
array_map(unlink(...), glob($fixture . '/config/*.php'));
rmdir($fixture . '/config');
array_map(unlink(...), glob($fixture . '/sess_*') ?: []);
$remove = static function (string $path) use (&$remove): void {
    if (is_link($path) || !is_dir($path)) {
        unlink($path);
        return;
    }
    foreach (scandir($path) as $name) {
        if ($name !== '.' && $name !== '..') {
            $remove($path . '/' . $name);
        }
    }
    rmdir($path);
};
// Storage the application created for itself; it holds no links into the repository.
if (is_dir($fixture . '/storage') && !is_link($fixture . '/storage')) {
    $remove($fixture . '/storage');
}
rmdir($fixture);
exit($status);
