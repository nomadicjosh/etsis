<?php

declare(strict_types=1);

namespace Tests\Support\Modules;

use Application\Modules\Module;
use Application\Modules\ModuleContext;
use LogicException;

abstract class CatalogFixtureModule implements Module
{
    public function register(ModuleContext $context): void
    {
        throw new LogicException('Catalog discovery must not instantiate or register a module.');
    }
}
