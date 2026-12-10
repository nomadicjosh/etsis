<?php

declare(strict_types=1);

namespace Tests\Support\Modules;

use Application\Modules\ModuleManifest;

final class CycleFixtureModule extends CatalogFixtureModule
{
    public static function manifest(): ModuleManifest
    {
        return new ModuleManifest('cycle', '1.0.0', requires: ['cycle' => '^1.0']);
    }
}
