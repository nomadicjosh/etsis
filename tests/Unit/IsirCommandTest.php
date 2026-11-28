<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Console\Commands\ImportIsirCommand;
use Codefy\Framework\Application;
use Infrastructure\Aid\IsirIntake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class IsirCommandTest extends TestCase
{
    public static function invalidYears(): iterable
    {
        yield 'missing' => [null];
        yield 'unknown layout' => ['2028'];
        yield 'same indicator another decade' => ['2036'];
        yield 'label instead of start year' => ['2027-28'];
        yield 'calendar shorthand' => ['27'];
        yield 'non-integral year' => ['2027.0'];
    }

    #[DataProvider('invalidYears')]
    public function testAnExplicitReviewedYearIsRequiredBeforeResolvingThePrivateIntake(
        ?string $year,
    ): void {
        $app = new Application(['basePath' => dirname(__DIR__, 2)]);
        $app->delegate(
            IsirIntake::class,
            static fn() => throw new \LogicException('Unexpected private source access.'),
        );
        $args = ['--actor' => '00000000000000000000000001', '--file' => '/fictional/private/source.dat',
            '--reference' => 'FICTIONAL'];
        if ($year !== null) {
            $args['--award-year'] = $year;
        }
        $tester = new CommandTester(new ImportIsirCommand($app));
        self::assertSame(2, $tester->execute($args));
        self::assertStringContainsString('reviewed award-year start', $tester->getDisplay());
        self::assertStringNotContainsString('/fictional/private', $tester->getDisplay());
    }
}
