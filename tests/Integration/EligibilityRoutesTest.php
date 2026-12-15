<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class EligibilityRoutesTest extends TestCase
{
    public function testRealProvidersEnforcePrivateStaffAndOwnerReviewedRoutes(): void
    {
        $process = new Process([
            PHP_BINARY,
            "-d",
            "memory_limit=96M",
            dirname(__DIR__) . "/Support/ConsoleStatusSmoke.php",
            "check-aid-eligibility",
        ]);
        // This subprocess exercises the complete provider-backed eligibility journey across multiple award years.
        $process->setTimeout(60);
        $process->run();
        self::assertSame(
            0,
            $process->getExitCode(),
            $process->getErrorOutput() . $process->getOutput(),
        );
    }
}
