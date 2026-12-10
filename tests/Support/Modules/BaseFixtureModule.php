<?php

declare(strict_types=1);

namespace Tests\Support\Modules;

use Application\Modules\ModuleManifest;

final class BaseFixtureModule extends CatalogFixtureModule
{
    public static function manifest(): ModuleManifest
    {
        return new ModuleManifest('base', '1.5.0');
    }
}
