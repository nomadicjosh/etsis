<?php

declare(strict_types=1);

// Separate process, fictional configuration, no institutional database or .env.
// Boots the real application and resolves the handler of every command and query through the application buses.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$fixture = sys_get_temp_dir() . '/etsis-bus-checks-' . bin2hex(random_bytes(6));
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
    if (!$app->make(\Codefy\CommandBus\CommandBus::class) instanceof \Codefy\CommandBus\Odin) {
        throw new RuntimeException('The command bus is not the application Odin bus.');
    }
    if (!$app->make(\Codefy\QueryBus\QueryBus::class) instanceof \Codefy\QueryBus\Enquire) {
        throw new RuntimeException('The query bus is not the application Enquire bus.');
    }
    $container = new \Codefy\CommandBus\Containers\InjectorContainer($app);
    $commands = new \Codefy\CommandBus\Resolvers\NativeCommandHandlerResolver($container);
    $queries = new \Codefy\QueryBus\Resolvers\NativeQueryHandlerResolver($container);
    $resolved = 0;
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src/Domain'));
    foreach ($files as $file) {
        if (!preg_match('#/src/Domain/(\w+)/(Command|Query)/(\w+(?:Command|Query))\.php$#', $file->getPathname(), $m)) {
            continue;
        }
        $class = 'Domain\\' . $m[1] . '\\' . $m[2] . '\\' . $m[3];
        $message = new ReflectionClass($class)->newInstanceWithoutConstructor();
        if ($message instanceof \Codefy\QueryBus\Query) {
            $handler = $queries->resolve($message);
        } else {
            $handler = $commands->resolve($message);
        }
        if ($handler::class !== $class . 'Handler') {
            throw new RuntimeException('Unexpected handler for ' . $class . ': ' . $handler::class);
        }
        $resolved++;
    }
    if ($resolved < 10) {
        throw new RuntimeException('Too few commands and queries were found: ' . $resolved);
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
