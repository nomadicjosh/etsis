<?php

declare(strict_types=1);

namespace Tests\Support\Modules;

use Application\Modules\ModuleManifest;

final class MigrationFixtureModule extends CatalogFixtureModule
{
    public static function manifest(): ModuleManifest
    {
        return new ModuleManifest('migration-fixture', '1.0.0', migrations: [
            __DIR__ . '/migrations/20990101000000_CreateFictionalModuleSettings.php',
        ]);
    }
}
