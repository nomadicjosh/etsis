<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class HistoryRecoveryCommandTest extends TestCase
{
    public function testRealTriageAndContainmentCommandsIsolateContainAndReleaseAFictionalStream(): void
    {
        $process = new Process([PHP_BINARY, '-d', 'memory_limit=128M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-history-recovery']);
        $process->setTimeout(60);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
    }
}
