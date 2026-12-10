<?php

declare(strict_types=1);

namespace Tests\Support\Modules;

use Application\Modules\ModuleManifest;

final class DependentFixtureModule extends CatalogFixtureModule
{
    public static function manifest(): ModuleManifest
    {
        return new ModuleManifest('dependent', '1.0.0', requires: ['base' => '^1.1']);
    }
}
