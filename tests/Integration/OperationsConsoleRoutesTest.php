<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class OperationsConsoleRoutesTest extends TestCase
{
    public function testActualRoutesProvidersCsrfPrivateResultsAndConsoleEntryPoint(): void
    {
        $p = new Process([PHP_BINARY, '-d', 'memory_limit=96M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-operations-console']);
        $p->setTimeout(15);
        $p->run();
        self::assertSame(0, $p->getExitCode(), $p->getOutput() . $p->getErrorOutput());
    }
}
