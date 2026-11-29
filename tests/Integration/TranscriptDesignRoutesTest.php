<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class TranscriptDesignRoutesTest extends TestCase
{
    public function testRealProvidersEnforceCsrfCurrentDutiesAndPrivateOwnerCopies(): void
    {
        $p = new Process([
            PHP_BINARY,
            "-d",
            "memory_limit=96M",
            dirname(__DIR__) . "/Support/ConsoleStatusSmoke.php",
            "check-transcript-layouts",
        ]);
        $p->setTimeout(20);
        $p->run();
        self::assertSame(
            0,
            $p->getExitCode(),
            $p->getErrorOutput() . $p->getOutput(),
        );
    }
}
