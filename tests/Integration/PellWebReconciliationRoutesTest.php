<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class PellWebReconciliationRoutesTest extends TestCase
{
    public function testActualWebFinancialRoutesPreserveRequiredFactsCsrfPrivacyAndCurrentIndependentDuties(): void
    {
        $p = new Process([PHP_BINARY, '-d', 'memory_limit=96M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-pell-web-reconciliation']);
        $p->setTimeout(20);
        $p->run();
        self::assertSame(0, $p->getExitCode(), $p->getErrorOutput() . $p->getOutput());
    }
}
