<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class PellCorrectionRoutesTest extends TestCase
{
    public static function routes(): array
    {
        return [['school'], ['web']];
    }

    #[DataProvider('routes')]
    public function testActualCorrectionRoutesRequireExplicitFactsAndPrivateIndependentAuthority(string $kind): void
    {
        $p = new Process([PHP_BINARY, '-d', 'memory_limit=96M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-pell-correction-' . $kind]);
        $p->setTimeout(20);
        $p->run();
        self::assertSame(0, $p->getExitCode(), $p->getErrorOutput() . $p->getOutput());
    }
}
