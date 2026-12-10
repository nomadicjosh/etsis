# Application modules

Use a module to add a feature such as an institutional dashboard without changing a core controller. Module API `1.0.0` supports Composer autoloading, dependency checks, services, protected controllers and routes, view namespaces, workspace links, static assets, console commands, migrations, named action and filter hooks, and typed PSR-14 listeners.

## Install, enable and disable

Modules are **trusted server-side PHP**, equivalent to deploying application code. There is no browser upload or package installer. Install and pin a reviewed Composer package through your deployment workflow. Add its entry-point class to `packages` in `config/modules.php`. Do not place PHP, package dependencies, templates or migrations in `public/`.

1. Review the package, its Composer dependencies and any migration before deployment.
2. Run `php codex sis:modules --json` to list installed modules and validate their enablement, API versions and dependency constraints.
3. If the package declares migrations, back up the database and run the ordinary deployment migration workflow with the module still disabled. Registration and activation do not run migrations.
4. Add the module ID to `SIS_ENABLED_MODULES` as part of a comma-separated list. Enable any dependencies explicitly and restart long-running PHP processes using the new configuration.
5. To disable a module, remove its ID and restart those processes. Remove or disable dependent modules first. Its routes, command registrations, navigation and listeners stop being registered. Its data, applied migration receipts and deliberately deployed public assets are not removed.

Disabled packages continue to contribute their declared migration files to the migration runner. Keep the package installed while its migration history is part of rollbacks or audits. Uninstalling is a separate, deliberate operation. The core does not drop module data or reverse shared history on a toggle.

When upgrading a deployment whose local Composer lock predates this module API, resolve the new direct dependencies before starting PHP workers:

```sh
composer update composer/semver psr/event-dispatcher qubus/event-dispatcher --no-scripts
```

Use the deployment's resolved lock for subsequent installs. The three packages were already installed in the development checkout, and adding them as direct requirements did not change their resolved versions.

## Author a module

Start with the [step-by-step analytics dashboard tutorial](development/module-development.md), then use the [release and distribution guide](development/module-distribution.md) to prepare an installable package.

The [example module](../src/Application/Modules/Example/ExampleModule.php) implements the complete entry point. Put your implementation under your own Composer PSR-4 namespace. Return a `ModuleManifest` with a unique lower-case ID, package version and supported module API constraint. The optional `requires` map binds other module IDs to Composer version constraints. Missing, incompatible, disabled or circular dependencies stop activation. Dependencies register before consumers.

The registration callback receives a `ModuleContext`. It can declare:

- **Services.** Use `singleton()` for a module-owned service and inject it into a controller. Use normal Codefy dependency injection for application services. Register declarations before resolving services or views.
- **Routes.** Declare relative paths with `route()`. Server-rendered routes use `/admin/modules/{id}/` and API routes use `/sis/ui/modules/{id}/`. Use controller class/method pairs, named path parameters and an explicit duty. Codefy injects the request and dependencies. The application retains workspace authorization, firewall, CSRF, private caching and debug suppression. A duty is checked on every module request. A route cannot opt out of those checks using this API. Controllers still own any record-level authorization.
- **Views and navigation.** Register the template directory with `views()`, then render names such as `module-example::index` through the regular view layer. Call `navigation()` for a static GET page. Its link appears only when the signed-in account can access the route. Escape output and translate strings using the project helpers.
- **Assets.** Publish only built static files below `public/assets/modules/{id}/`. Use `asset()` for a URL. This does not serve arbitrary files or make a module's PHP public. Keep private data and credentials out of static files.
- **Console commands.** Use `command()` with a Codefy `ConsoleCommand` subclass named `module:{id}:...`. Commands are discovered only for enabled modules and do not bypass maintenance mode.
- **Migrations.** Declare absolute PHP file paths in the manifest. Use normal Codefy migration classes, globally unique timestamp prefixes and names, and portable schema operations. PhpMig resolves the conventional global class name from the filename. A namespaced implementation can provide that name with a thin alias file. Use the normal migration commands, not module startup callbacks. A route permission is never granted automatically. If a module introduces a new duty, define it using the usual permission migration and assign it deliberately.

### Actions, filters and typed events

Use an **action** when the host is announcing a named point and does not need a result. An action receives the arguments supplied by the emitter. Use a **filter** when the host is deliberately handing off a value to be transformed. Each callback returns the value for the next callback. Lower named-hook priority runs first and registration order breaks ties. Names are dotted, such as `module.example.message`.

Use **PSR-14** for typed application notifications with a documented payload. Modules declare listeners using `listen()`. Emit typed events through the existing service bound to `Psr\EventDispatcher\EventDispatcherInterface`. For typed listeners the existing Qubus provider runs higher priorities first. A hook is not a new authoritative event stream, background job, transaction, or after-commit guarantee.

The initial core extension points are:

| Extension point | Contract |
| --- | --- |
| `sis.modules.ready` action | Receives `ModulesReady` after active contributions are registered and routes are available. |
| `ModulesReady` PSR-14 event | Provides active module IDs and versions, without per-user data. |
| `sis.workspace.module-links` filter | Receives registered link keys. It can reorder or hide them. Returned keys must already belong to enabled modules, and the host rechecks each duty. |

A module can publish its own hooks and events. Treat boot callbacks as registration or in-memory setup, not a place for I/O, external sends or academic or financial writes. Never attach protected event payloads or private profile data to a general extension hook. Module PHP runs with application privileges and is not sandboxed. There is no third-party package signing, marketplace, or browser installation in this API.

## Try the example

It is installed but disabled by default. To inspect and run it from the shell:

```sh
SIS_ENABLED_MODULES=example php codex sis:modules --json
SIS_ENABLED_MODULES=example php codex module:example:status
```

For a local browser deployment, set the same setting in that installation's environment, restart its PHP workers, then open **Tools → Example module** in the staff workspace. The page, stylesheet, filtered text and private status endpoint demonstrate the extension API without reading or changing any student record.
