<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Console\Commands\RebuildIsirPeopleCommand;
use Codefy\Framework\Application;
use Codefy\Framework\Console\ConsoleCommand;
use Domain\Aid\Service\IsirPersonIndexRebuilder;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RebuildIsirPeopleCommandTest extends TestCase
{
    public function testInvalidCursorIsRefusedBeforeResolvingThePrivateSourceService(): void
    {
        $app = new Application(['basePath' => dirname(__DIR__, 2)]);
        $app->delegate(
            IsirPersonIndexRebuilder::class,
            static fn() => throw new \LogicException('Unexpected private source.')
        );
        $t = new CommandTester(new RebuildIsirPeopleCommand($app));
        self::assertSame(1, $t->execute(['--after' => 'invalid', '--json' => true]));
        self::assertSame(
            ['status' => 'invalid_input'],
            json_decode($t->getDisplay(), true, flags: JSON_THROW_ON_ERROR)
        );
        self::assertTrue(is_subclass_of(RebuildIsirPeopleCommand::class, ConsoleCommand::class));
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/src/Application/Console/Commands/RebuildIsirPeopleCommand.php'
        );
        self::assertDoesNotMatchRegularExpression('/\btrans(?:_html|_attr)?\s*\(/', $source);
    }

    public function testFailureDoesNotDisclosePrivateExceptionDetails(): void
    {
        $app = new Application(['basePath' => dirname(__DIR__, 2)]);
        $app->delegate(
            IsirPersonIndexRebuilder::class,
            static fn() => throw new \RuntimeException('FICTIONAL.PRIVATE.DSN')
        );
        $t = new CommandTester(new RebuildIsirPeopleCommand($app));
        self::assertSame(1, $t->execute(['--json' => true]));
        self::assertSame(['status' => 'not_verified'], json_decode($t->getDisplay(), true, flags: JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('FICTIONAL.PRIVATE', $t->getDisplay());
    }

    public function testSuccessfulBoundedRepairChangesOnlyTheSupportProjection(): void
    {
        $app = new Application(['basePath' => dirname(__DIR__, 2)]);
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $f = new \Tests\Support\IsirFixture();
        $f->service->receive($f::source());
        $f->sis->sql->execute('UPDATE sis_isir_applications SET people_indexed = 0');
        $history = $f->sis->sql->rows('sis_history_events');
        $app->delegate(IsirPersonIndexRebuilder::class, static fn() =>
            new IsirPersonIndexRebuilder($f->ledger, $f->roles, $f->sis->transactions));
        $t = new CommandTester(new RebuildIsirPeopleCommand($app));
        self::assertSame(0, $t->execute(['--json' => true]));
        self::assertSame(
            ['status' => 'complete', 'applications' => 1, 'next_after' => null],
            json_decode($t->getDisplay(), true, flags: JSON_THROW_ON_ERROR)
        );
        self::assertSame($history, $f->sis->sql->rows('sis_history_events'));
        self::assertSame(1, (int) $f->sis->sql->rows('sis_isir_applications')[0]['people_indexed']);
    }
}
