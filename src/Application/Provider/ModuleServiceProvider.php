<?php

declare(strict_types=1);

namespace Application\Provider;

use Application\Modules\ModuleCatalog;
use Application\Modules\ModuleHooks;
use Application\Modules\ModuleRuntime;
use Codefy\Framework\Support\CodefyServiceProvider;

final class ModuleServiceProvider extends CodefyServiceProvider
{
    public function register(): void
    {
        $app = $this->codefy;
        $app->singleton(ModuleCatalog::class, static fn() => ModuleCatalog::fromConfig($app->configContainer));
        $app->share(new ModuleHooks());
        $app->singleton(ModuleRuntime::class, static fn() => new ModuleRuntime(
            $app,
            $app->make(ModuleCatalog::class),
            $app->make(ModuleHooks::class),
        ));
        $app->booting(static fn() => $app->make(ModuleRuntime::class)->register());
        $app->booted(static fn() => $app->make(ModuleRuntime::class)->ready());
    }
}
