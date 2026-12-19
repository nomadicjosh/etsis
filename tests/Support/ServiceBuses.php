<?php

declare(strict_types=1);

// The application's command and query buses for tests that compose services without the providers: each
// handler is built from the given service instances, matched to its constructor parameters by type.

use Codefy\CommandBus\Busses\SynchronousCommandBus;
use Codefy\CommandBus\CommandBus;
use Codefy\CommandBus\Container;
use Codefy\CommandBus\Odin;
use Codefy\CommandBus\Resolvers\NativeCommandHandlerResolver;
use Codefy\QueryBus\Busses\SynchronousQueryBus;
use Codefy\QueryBus\Enquire;
use Codefy\QueryBus\QueryBus;
use Codefy\QueryBus\Resolvers\NativeQueryHandlerResolver;

final readonly class ServiceBuses implements Container
{
    /** @var list<object> */
    private array $services;

    public function __construct(object ...$services)
    {
        $this->services = array_values($services);
    }

    public function commands(): CommandBus
    {
        return new Odin(new SynchronousCommandBus(new NativeCommandHandlerResolver($this)));
    }

    public function queries(): QueryBus
    {
        return new Enquire(new SynchronousQueryBus(new NativeQueryHandlerResolver($this)));
    }

    public function make(string $className): mixed
    {
        $constructor = new ReflectionClass($className)->getConstructor();
        $arguments = [];
        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $match = null;
            foreach ($this->services as $service) {
                if ($type instanceof ReflectionNamedType && is_a($service, $type->getName())) {
                    $match = $service;
                    break;
                }
            }
            $arguments[] = $match ?? throw new LogicException($className . ' needs ' . $type . '.');
        }
        return new $className(...$arguments);
    }
}
