<?php

declare(strict_types=1);

use Application\Modules\ModuleRuntime;
use Codefy\Framework\Proxy\Codefy;
use Domain\Shared\Exception\RecordNotFoundException;
use Qubus\Routing\Interfaces\Mappable;
use Qubus\Routing\Psr7Router;

return static function (Psr7Router $router): void {
    /** @var Psr7Router&Mappable $router */
    Codefy::$PHP->make(ModuleRuntime::class)->mount($router);

    // Disabled or unknown extension routes must not fall through to the public page builder.
    $missing = static fn() => throw new RecordNotFoundException();
    foreach (['/admin/modules', '/sis/ui/modules'] as $prefix) {
        $methods = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];
        $router->map($methods, $prefix . '/', $missing);
        $router->map($methods, $prefix . '/{unmatched}/', $missing)->where(['unmatched' => '.*']);
    }
};
