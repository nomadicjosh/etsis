<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Hosts often confine PHP with open_basedir; path checks must not turn its warnings into failed requests. */
final class OpenBasedirPathChecksTest extends TestCase
{
    public function testPrivatePathChecksStopAtTheOpenBasedirBoundaryWithoutAWarning(): void
    {
        $project = dirname(__DIR__, 2);
        $process = new Process([
            PHP_BINARY,
            '-d',
            'open_basedir=' . $project . PATH_SEPARATOR . sys_get_temp_dir(),
            dirname(__DIR__) . '/Support/OpenBasedirPathSmoke.php',
        ]);
        $process->setTimeout(60);
        $process->run();

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
        self::assertSame(
            ['project' => true, 'outside' => false, 'root' => false, 'runner_ready' => false],
            json_decode(trim($process->getOutput()), true, 4, JSON_THROW_ON_ERROR),
        );
    }

    public function testEveryPathIsReachableWithoutOpenBasedir(): void
    {
        if ((string) ini_get('open_basedir') !== '') {
            self::markTestSkipped('This runtime already sets open_basedir.');
        }
        self::assertTrue(\Infrastructure\Backup\PrivateBackupPaths::reachable('/'));
        self::assertTrue(\Infrastructure\Backup\PrivateBackupPaths::reachable('/usr/bin/php'));
    }
}
