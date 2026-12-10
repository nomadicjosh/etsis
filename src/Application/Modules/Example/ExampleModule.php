<?php

declare(strict_types=1);

namespace Application\Modules\Example;

use Application\Modules\Module;
use Application\Modules\ModuleContext;
use Application\Modules\ModuleManifest;
use Application\Modules\ModulesReady;

use function Codefy\Framework\Helpers\trans;

final class ExampleModule implements Module
{
    public static function manifest(): ModuleManifest
    {
        return new ModuleManifest('example', '1.0.0');
    }

    public function register(ModuleContext $context): void
    {
        $context->views(__DIR__ . '/views');
        $context->singleton(ExampleStatus::class, static fn() => new ExampleStatus());
        $context->route('home', '', ['GET'], [ExampleController::class, 'page'], 'admin:dashboard');
        $context->route(
            'status',
            'status',
            ['GET'],
            [ExampleController::class, 'status'],
            'sis:student:read',
            api: true,
        );
        $context->route(
            'preview',
            'preview/{selection}',
            ['POST'],
            [ExampleController::class, 'preview'],
            'sis:student:read',
            api: true,
        );
        $context->navigation('home', trans('Example module'));
        $context->command(ExampleStatusCommand::class);
        $context->filter(
            'module.example.message',
            static fn(string $value): string => $value . ' ' . trans('Module filters are active.'),
        );
        $context->action('sis.modules.ready', static function (ModulesReady $ready) use ($context): void {
            if (isset($ready->versions['example'])) {
                $context->resolve(ExampleStatus::class)->actionReceived();
            }
        });
        $context->listen(ModulesReady::class, static function (ModulesReady $ready) use ($context): void {
            if (isset($ready->versions['example'])) {
                $context->resolve(ExampleStatus::class)->eventReceived();
            }
        });
    }
}
