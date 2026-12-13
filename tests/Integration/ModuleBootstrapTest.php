<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Console\Kernel;
use Codefy\Framework\Console\Commands\MigrateUpCommand;
use Infrastructure\Persistence\SqlRecords;
use Infrastructure\Persistence\SqliteConnection;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;
use Tests\Support\Modules\MigrationFixtureModule;

use function Codefy\Framework\Helpers\get_fresh_bootstrap;

final class ModuleBootstrapTest extends TestCase
{
    public function testCliListsAndRunsTheEnabledModuleCommand(): void
    {
        $root = dirname(__DIR__, 2);
        $environment = ['APP_BASE_PATH' => $root];
        $inventory = new Process(
            [PHP_BINARY, 'codex', 'sis:modules', '--json'],
            $root,
            $environment + ['SIS_ENABLED_MODULES' => ''],
        );
        $inventory->mustRun();
        $modules = json_decode($inventory->getOutput(), true, flags: JSON_THROW_ON_ERROR)['modules'];
        self::assertFalse($modules[0]['enabled']);
        $active = new Process(
            [PHP_BINARY, 'codex', 'module:example:status'],
            $root,
            $environment + ['SIS_ENABLED_MODULES' => 'example'],
        );
        $active->mustRun();
        self::assertStringContainsString('Example module is active.', $active->getOutput());
    }

    public function testInstalledDisabledModuleMigrationUsesTheActualRunnerWithoutBootingTheModule(): void
    {
        require_once dirname(__DIR__) . '/Support/Modules/CatalogFixtureModule.php';
        require_once dirname(__DIR__) . '/Support/Modules/MigrationFixtureModule.php';
        $app = get_fresh_bootstrap();
        $app->configContainer->array('modules.packages');
        $app->configContainer->setConfigKey('modules', [
            'packages' => [MigrationFixtureModule::class], 'enabled' => [],
        ]);
        $connection = new SqliteConnection(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $app->delegate(Connection::class, static fn() => $connection);
        $app->make(Kernel::class)->bootstrap();
        $test = new CommandTester(new MigrateUpCommand($app));
        $sql = new SqlRecords($connection->queryBuilder());
        self::assertFalse($sql->tableExists('fictional_module_settings'));
        self::assertSame(0, $test->execute(['version' => '20990101000000']));
        self::assertTrue($sql->tableExists('fictional_module_settings'));
        self::assertSame(0, $test->execute(['version' => '20990101000000']));
        self::assertStringContainsString('Migration version already exists', $test->getDisplay());
    }
}
