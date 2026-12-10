<?php

declare(strict_types=1);

namespace Application\Modules;

use Closure;
use Codefy\Framework\Console\ConsoleCommand;

/** Contribution surface for one module. Paths and route names are relative to the module. */
final readonly class ModuleContext
{
    public function __construct(private string $id, private ModuleRuntime $runtime)
    {
    }

    public function views(string $directory): void
    {
        $this->runtime->viewsAt($this->id, $directory);
    }

    public function singleton(string $class, Closure $factory): void
    {
        $this->runtime->service($class, $factory);
    }

    /** Resolve a framework or module service inside a listener after registration. */
    public function resolve(string $class): object
    {
        return $this->runtime->resolve($class);
    }

    /**
     * @param list<string> $methods
     * @param array{class-string, string} $handler
     */
    public function route(
        string $name,
        string $path,
        array $methods,
        array $handler,
        string $permission,
        bool $api = false,
    ): void {
        $this->runtime->route($this->id, $name, $path, $methods, $handler, $permission, $api);
    }

    public function navigation(string $route, string $label, string $icon = 'puzzle'): void
    {
        $this->runtime->link($this->id, $route, $label, $icon);
    }

    /** @param class-string<ConsoleCommand> $command */
    public function command(string $command): void
    {
        $this->runtime->command($this->id, $command);
    }

    public function action(string $hook, callable $listener, int $priority = 10): void
    {
        $this->runtime->requireRegistration();
        $this->runtime->hooks->addAction($hook, $listener, $priority);
    }

    public function filter(string $hook, callable $listener, int $priority = 10): void
    {
        $this->runtime->requireRegistration();
        $this->runtime->hooks->addFilter($hook, $listener, $priority);
    }

    /** @param class-string $event */
    public function listen(string $event, callable $listener, int $priority = 1): void
    {
        $this->runtime->listen($event, $listener, $priority);
    }

    /** URL of a static asset deliberately published by the installer. */
    public function asset(string $path): string
    {
        return ModuleRuntime::assetUrl($this->id, $path);
    }
}
