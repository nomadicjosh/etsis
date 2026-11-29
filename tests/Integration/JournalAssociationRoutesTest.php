<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class JournalAssociationRoutesTest extends TestCase
{
    public function testRealProvidersProtectManualJournalReviewAcceptanceAndUnlinking(): void
    {
        $p = new Process([PHP_BINARY, '-d', 'memory_limit=96M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-journal-associations']);
        $p->setTimeout(20);
        $p->run();
        self::assertSame(0, $p->getExitCode(), $p->getErrorOutput() . $p->getOutput());
    }
}
