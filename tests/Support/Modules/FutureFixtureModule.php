<?php

declare(strict_types=1);

namespace Tests\Support\Modules;

use Application\Modules\ModuleManifest;

final class FutureFixtureModule extends CatalogFixtureModule
{
    public static function manifest(): ModuleManifest
    {
        return new ModuleManifest('future', '1.0.0', api: '^9.0');
    }
}
