<?php

declare(strict_types=1);

namespace Application\Modules;

use InvalidArgumentException;
use Qubus\EventDispatcher\EventDispatcher;
use Qubus\EventDispatcher\Providers\PrioritizedProvider;

/** Application-scoped hooks. Lower priority runs first, in registration order on a tie. */
final readonly class ModuleHooks
{
    private PrioritizedProvider $actions;
    private PrioritizedProvider $filters;

    public function __construct()
    {
        $this->actions = new PrioritizedProvider();
        $this->filters = new PrioritizedProvider();
    }

    public function addAction(string $hook, callable $listener, int $priority = 10): void
    {
        $this->validate($hook, $priority);
        $this->actions->listen(ModuleHookInvocation::class, static function (ModuleHookInvocation $call) use (
            $hook,
            $listener
        ): void {
            if ($call->name === $hook) {
                $listener(...$call->arguments);
            }
        }, -$priority);
    }

    public function addFilter(string $hook, callable $listener, int $priority = 10): void
    {
        $this->validate($hook, $priority);
        $this->filters->listen(ModuleHookInvocation::class, static function (ModuleHookInvocation $call) use (
            $hook,
            $listener
        ): void {
            if ($call->name === $hook) {
                $call->value = $listener($call->value, ...$call->arguments);
            }
        }, -$priority);
    }

    public function doAction(string $hook, mixed ...$args): void
    {
        (new EventDispatcher($this->actions))->dispatch(new ModuleHookInvocation($hook, $args));
    }

    public function applyFilters(string $hook, mixed $value, mixed ...$args): mixed
    {
        $call = new ModuleHookInvocation($hook, $args, $value);
        (new EventDispatcher($this->filters))->dispatch($call);
        return $call->value;
    }

    private function validate(string $hook, int $priority): void
    {
        if (
            !preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/D', $hook)
            || strlen($hook) > 120 || $priority < -10000 || $priority > 10000
        ) {
            throw new InvalidArgumentException('Invalid module hook name or priority.');
        }
    }
}
