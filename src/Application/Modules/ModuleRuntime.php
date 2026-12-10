<?php

declare(strict_types=1);

namespace Application\Modules;

use Closure;
use Codefy\Framework\Application;
use Codefy\Framework\Http\RequestContext;
use LogicException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;
use Qubus\EventDispatcher\Providers\PrioritizedProvider;
use Qubus\Routing\Interfaces\Mappable;
use Qubus\Routing\Invoker;
use Qubus\Routing\Psr7Router;
use Qubus\Routing\Route\RouteAttributes;
use Qubus\Routing\Route\RouteParams;
use Codefy\Framework\Console\ConsoleCommand;

final class ModuleRuntime
{
    private bool $registered = false;
    private bool $ready = false;
    private bool $registering = false;
    private array $routes = [];
    private array $paths = [];
    private array $views = [];
    private array $links = [];
    private array $commands = [];
    private array $services = [];
    private array $versions = [];

    public function __construct(
        private readonly Application $app,
        private readonly ModuleCatalog $catalog,
        public readonly ModuleHooks $hooks,
    ) {
    }

    public function register(): void
    {
        if ($this->registered) {
            return;
        }
        $active = $this->catalog->active();
        $this->registered = true;
        $this->registering = true;
        try {
            foreach ($active as ['class' => $class, 'manifest' => $manifest]) {
                $this->versions[$manifest->id] = $manifest->version;
                $this->app->make($class)->register(new ModuleContext($manifest->id, $this));
            }
        } finally {
            $this->registering = false;
        }
    }

    public function ready(): void
    {
        if (!$this->registered || $this->ready || $this->versions === []) {
            return;
        }
        $this->ready = true;
        $event = new ModulesReady($this->versions);
        $this->hooks->doAction('sis.modules.ready', $event);
        $this->app->make(EventDispatcherInterface::class)->dispatch($event);
    }

    public function service(string $class, Closure $factory): void
    {
        $this->requireRegistration();
        if (
            !str_contains($class, '\\') || !class_exists($class) && !interface_exists($class)
            || isset($this->services[$class])
        ) {
            throw new LogicException('Invalid or duplicate module service binding.');
        }
        $this->services[$class] = true;
        $this->app->singleton($class, $factory);
        $this->app->share($class);
    }

    public function resolve(string $class): object
    {
        return $this->app->make($class);
    }

    public function viewsAt(string $module, string $directory): void
    {
        $this->requireRegistration();
        $path = realpath($directory);
        $public = realpath($this->app->publicPath());
        $public = $public === false ? $this->app->publicPath() : $public;
        if (
            $path === false || !is_dir($path) || $path === $public
            || str_starts_with($path, $public . DIRECTORY_SEPARATOR)
            || isset($this->views['module-' . $module])
        ) {
            throw new LogicException('A module view directory must exist outside the public web root.');
        }
        $this->views['module-' . $module] = $path;
    }

    public function viewNamespaces(): array
    {
        return $this->views;
    }

    public function route(
        string $module,
        string $name,
        string $path,
        array $methods,
        array $handler,
        string $permission,
        bool $api,
    ): void {
        $this->requireRegistration();
        $relative = trim($path, '/');
        $key = $module . '.' . $name;
        if (
            !ModuleManifest::validId($name) || isset($this->routes[$key]) || strlen($relative) > 160
            || ($relative !== '' && !preg_match(
                '#^(?:[a-z0-9][a-z0-9-]*|\{[a-z][a-z0-9_]*\})(?:/(?:[a-z0-9][a-z0-9-]*|\{[a-z][a-z0-9_]*\}))*$#D',
                $relative
            ))
            || !array_is_list($methods) || $methods === []
            || !array_all($methods, static fn(mixed $method): bool =>
                in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true))
            || count(array_unique($methods)) !== count($methods)
            || !array_is_list($handler) || count($handler) !== 2 || !is_string($handler[0])
            || !is_string($handler[1]) || !method_exists($handler[0], $handler[1])
            || !(new \ReflectionMethod($handler[0], $handler[1]))->isPublic()
            || !preg_match('/^[a-z][a-z0-9-]*(?::[a-z][a-z0-9-]*)+$/D', $permission)
        ) {
            throw new LogicException('Invalid module route declaration.');
        }
        $url = ($api ? '/sis/ui/modules/' : '/admin/modules/') . $module . '/'
        . ($relative === '' ? '' : $relative . '/');
        $shape = preg_replace('/\{[^}]+\}/', '{}', $url);
        foreach ($methods as $method) {
            if (isset($this->paths[$method . $shape])) {
                throw new LogicException('Duplicate module route path.');
            }
            $this->paths[$method . $shape] = true;
        }
        $this->routes[$key] = [
            'url' => $url, 'methods' => $methods, 'handler' => $handler, 'permission' => $permission, 'api' => $api,
        ];
    }

    /** @param Psr7Router&Mappable $router */
    public function mount(Psr7Router $router): void
    {
        foreach ($this->routes as $name => $route) {
            $handler = function () use ($route): mixed {
                // Keep Composer controller namespaces and the selected route parameters intact.
                $request = RequestContext::get();
                [$class, $method] = $route['handler'];
                $params = $request->getAttribute(RouteAttributes::PARAMS);
                return (new Invoker($this->app))->setRequest($request)->call(
                    [$this->app->make($class), $method],
                    $params instanceof RouteParams ? $params->toArray() : [],
                );
            };
            $router->map($route['methods'], $route['url'], $handler)
                ->name('module.' . $name)
                ->middleware(['module.access:' . $route['permission']]);
        }
    }

    public function link(string $module, string $route, string $label, string $icon): void
    {
        $this->requireRegistration();
        $key = $module . '.' . $route;
        $target = $this->routes[$key] ?? null;
        if (
            $target === null || $target['api'] || !in_array('GET', $target['methods'], true)
            || str_contains($target['url'], '{') || isset($this->links[$key])
            || trim($label) === '' || mb_strlen($label) > 100 || !ModuleManifest::validId($icon)
        ) {
            throw new LogicException('Invalid module workspace link.');
        }
        $this->links[$key] = ['label' => $label, 'icon' => $icon] + $target;
    }

    /** Hooks can reorder or hide registered links, never manufacture a route or override its permission. */
    public function navigation(callable $allows): array
    {
        $selection = $this->hooks->applyFilters('sis.workspace.module-links', array_keys($this->links));
        if (!is_array($selection) || !array_is_list($selection) || count($selection) > count($this->links)) {
            throw new LogicException('Invalid selection from the module navigation filter.');
        }
        $visible = [];
        foreach ($selection as $key) {
            if (!is_string($key) || !isset($this->links[$key])) {
                throw new LogicException('Unknown module link in the module navigation filter.');
            }
            $entry = $this->links[$key];
            if ($allows($entry['permission'])) {
                $visible[$key] = [$entry['label'], $entry['icon'], $entry['url']];
            }
        }
        return $visible;
    }

    public function command(string $module, string $class): void
    {
        $this->requireRegistration();
        if (!is_subclass_of($class, ConsoleCommand::class) || isset($this->commands[$class])) {
            throw new LogicException('Invalid or duplicate module command.');
        }
        $this->commands[$class] = $module;
    }

    /** @return iterable<ConsoleCommand> */
    public function consoleCommands(): iterable
    {
        $names = [];
        foreach ($this->commands as $class => $module) {
            $command = $this->app->make($class);
            $name = $command->getName();
            if (
                $name === null || !str_starts_with($name, 'module:' . $module . ':') || isset($names[$name])
                || $command->getAliases() !== []
            ) {
                throw new LogicException('Module command names must use their module namespace without aliases.');
            }
            $names[$name] = true;
            yield $command;
        }
    }

    public function listen(string $event, callable $listener, int $priority): void
    {
        $this->requireRegistration();
        $provider = $this->app->make(ListenerProviderInterface::class);
        if ((!class_exists($event) && !interface_exists($event)) || !$provider instanceof PrioritizedProvider) {
            throw new LogicException('Modules require a valid event type and the configured Qubus listener provider.');
        }
        $provider->listen($event, $listener, $priority);
    }

    public function requireRegistration(): void
    {
        if (!$this->registering) {
            throw new LogicException('Module contributions may only be added during registration.');
        }
    }

    public static function assetUrl(string $module, string $path): string
    {
        if (
            !ModuleManifest::validId($module)
            || !preg_match('#^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:css|js|png|jpg|webp|woff2)$#D', $path)
        ) {
            throw new LogicException('Invalid public module asset path.');
        }
        return '/assets/modules/' . $module . '/' . $path;
    }
}
