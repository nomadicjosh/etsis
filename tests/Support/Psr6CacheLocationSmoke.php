<?php

declare(strict_types=1);

// Included only by Psr6CacheLocationTest in an isolated process, never by a public entry point.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
ob_start();
$app->make(\Codefy\Framework\Http\Kernel::class)->boot();
ob_end_clean();

$storage = dirname(__DIR__, 2) . '/storage';
$count = static fn(string $directory): int => count(glob($directory . '/@psr6_*') ?: []);
$rootBefore = $count($storage);
$cacheBefore = $count($storage . '/framework/cache/psr6');

$key = 'fictional_location_probe_' . bin2hex(random_bytes(8));
$pool = $app->make(\Psr\Cache\CacheItemPoolInterface::class);
$pool->save($pool->getItem($key)->set(1)->expiresAfter(60));
$pool->commit();
$result = [
    'root_added' => $count($storage) - $rootBefore,
    'cache_added' => $count($storage . '/framework/cache/psr6') - $cacheBefore,
];
$pool->deleteItem($key);
$pool->commit();

echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
