<?php

declare(strict_types=1);

namespace Application\Provider;

use Codefy\CommandBus\Busses\SynchronousCommandBus;
use Codefy\CommandBus\CommandBus;
use Codefy\CommandBus\Containers\InjectorContainer;
use Codefy\CommandBus\Odin;
use Codefy\CommandBus\Resolvers\NativeCommandHandlerResolver;
use Codefy\Framework\Support\CodefyServiceProvider;
use Codefy\QueryBus\Busses\SynchronousQueryBus;
use Codefy\QueryBus\Enquire;
use Codefy\QueryBus\QueryBus;
use Codefy\QueryBus\Resolvers\NativeQueryHandlerResolver;

/**
 * The application's command and query buses. Handlers resolve from the application container, so they
 * receive the same bindings, transaction boundary and access port as every other service; a handler
 * named "{Command}Handler" or "{Query}Handler" in the message's namespace is found by convention.
 */
final class BusServiceProvider extends CodefyServiceProvider
{
    public function register(): void
    {
        $this->codefy->delegate(CommandBus::class, fn(): CommandBus => new Odin(
            new SynchronousCommandBus(new NativeCommandHandlerResolver(new InjectorContainer($this->codefy))),
        ));
        $this->codefy->share(CommandBus::class);
        $this->codefy->delegate(QueryBus::class, fn(): QueryBus => new Enquire(
            new SynchronousQueryBus(new NativeQueryHandlerResolver(new InjectorContainer($this->codefy))),
        ));
        $this->codefy->share(QueryBus::class);
    }
}
