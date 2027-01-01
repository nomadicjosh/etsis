<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class Psr6CacheLocationTest extends TestCase
{
    public function testPsr6ItemsAreStoredUnderTheFrameworkCacheNotTheStorageRoot(): void
    {
        $process = new Process([PHP_BINARY, dirname(__DIR__) . '/Support/Psr6CacheLocationSmoke.php']);
        $process->setTimeout(60);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
        $result = json_decode((string) end($lines), true, 4, JSON_THROW_ON_ERROR);
        self::assertSame(['root_added' => 0, 'cache_added' => 1], $result);
    }
}
