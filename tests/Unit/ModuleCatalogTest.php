<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Modules\ModuleCatalog;
use Application\Modules\ModuleHooks;
use LogicException;
use PHPUnit\Framework\TestCase;
use Tests\Support\Modules\FutureFixtureModule;
use Tests\Support\Modules\CycleFixtureModule;
use Tests\Support\Modules\IncompatibleFixtureModule;
use Tests\Support\Modules\DependentFixtureModule;
use Tests\Support\Modules\BaseFixtureModule;

final class ModuleCatalogTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/Modules/CatalogFixtureModule.php';
        foreach (glob(dirname(__DIR__) . '/Support/Modules/*FixtureModule.php') ?: [] as $fixture) {
            require_once $fixture;
        }
    }

    public function testOnlyExplicitlyEnabledCompatibleModulesAreOrderedDependencyFirst(): void
    {
        $packages = [DependentFixtureModule::class, BaseFixtureModule::class];
        $catalog = new ModuleCatalog($packages, ['dependent', 'base']);
        self::assertSame(
            [BaseFixtureModule::class, DependentFixtureModule::class],
            array_column($catalog->active(), 'class'),
        );
        $disabled = new ModuleCatalog($packages, []);
        self::assertSame([], $disabled->active());
        self::assertSame([false, false], array_column($disabled->inventory(), 'enabled'));
    }

    public function testDependencyDoesNotSilentlyActivateAnInstalledPackage(): void
    {
        $catalog = new ModuleCatalog([DependentFixtureModule::class, BaseFixtureModule::class], ['dependent']);
        $this->expectException(LogicException::class);
        $catalog->active();
    }

    public function testVersionConstraintsAndCyclesFailClosed(): void
    {
        foreach (
            [
                [[IncompatibleFixtureModule::class, BaseFixtureModule::class], ['base', 'incompatible']],
                [[CycleFixtureModule::class], ['cycle']],
                [[FutureFixtureModule::class], ['future']],
            ] as [$classes, $ids]
        ) {
            try {
                (new ModuleCatalog($classes, $ids))->active();
                self::fail('Invalid module graph was accepted.');
            } catch (LogicException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    public function testHooksAreOrderedIsolatedAndReentrantIncludingNullValues(): void
    {
        $hooks = new ModuleHooks();
        $other = new ModuleHooks();
        $called = [];
        $hooks->addAction('test.action', static function ($value) use (&$called): void {
            $called[] = $value;
        }, 20);
        $hooks->addAction('test.action', static function () use (&$called): void {
            $called[] = 'first';
        }, 5);
        $hooks->doAction('test.action', null);
        self::assertSame(['first', null], $called);
        $other->doAction('test.action', 'isolated');
        self::assertSame(['first', null], $called);

        $hooks->addFilter('test.nested', static fn(string $value): string => strtoupper($value));
        $hooks->addFilter('test.filter', static fn(?string $value): string => ($value ?? 'null') . ':late', 20);
        $hooks->addFilter('test.filter', static fn(?string $value, string $suffix): string =>
            $hooks->applyFilters('test.nested', ($value ?? 'initial') . $suffix), 5);
        self::assertSame('INITIAL!:late', $hooks->applyFilters('test.filter', null, '!'));
        self::assertNull($other->applyFilters('test.filter', null));
    }
}
