# Build an etSIS module

Start here if you want to build a feature that an institution can install independently of etSIS. This guide builds a small staff analytics dashboard with fictional numbers. It requires no student data, database migration, or core controller change. It is a tutorial, not a reporting module shipped by etSIS.

- [Build the dashboard](#build-the-dashboard)
- [Install it locally](#install-it-locally)
- [Choose an extension point](#choose-an-extension-point)
- [Turn the example into institutional analytics](#turn-the-example-into-institutional-analytics)
- [Test the complete workflow](#test-the-complete-workflow)
- [Package and distribute a module](module-distribution.md)

## What etSIS and the module each own

Composer installs and autoloads the PHP package. The host explicitly registers its entry point and enables its module ID. A module declares contributions through the module API. The host resolves module dependencies and keeps its normal web protections in place. A package can be installed without being enabled.

Modules run as trusted PHP with application privileges. They are not sandboxed. Your module still owns its business rules, data-scope checks, output escaping, and the lifecycle of any data it creates. A route duty grants entry to the route, not implicit access to every record. Do not expose module PHP, templates, SQL, or configuration under the public document root.

Use the [built-in example](../../src/Application/Modules/Example/ExampleModule.php) as a working reference and the [operator guide](../modules.md) for site-level enablement.

## Build the dashboard

Use PHP 8.4 or newer and a working etSIS development checkout. Create a sibling directory named `etsis-analytics` with the following structure. Replace `your-org` and `YourOrg` with names you own before distribution. Keep the PHP namespace, paths, and entry point consistent.

```text
etsis-analytics/
├── composer.json
└── src/
    ├── AnalyticsModule.php
    ├── DashboardController.php
    └── views/
        └── dashboard.phtml
```

### Declare the package

Save this as `composer.json` in the module directory. It is an ordinary library, not a Composer execution plugin. etSIS provides the host API at runtime. Do not declare the etSIS root project as a module dependency. Add Composer requirements for other libraries your own package uses.

```json
{
    "name": "your-org/etsis-analytics",
    "description": "A fictional KPI dashboard example for etSIS.",
    "type": "library",
    "license": "MIT",
    "require": {
        "php": ">=8.4"
    },
    "autoload": {
        "psr-4": {
            "YourOrg\\EtsisAnalytics\\": "src/"
        }
    }
}
```

### Register one protected page

Save this as `src/AnalyticsModule.php`. The ID is a stable lowercase slug used in routes, views, and enablement. The manifest version identifies this release. The API constraint identifies compatible host module API versions. They are separate numbers even when they happen to match.

```php
<?php

declare(strict_types=1);

namespace YourOrg\EtsisAnalytics;

use Application\Modules\Module;
use Application\Modules\ModuleContext;
use Application\Modules\ModuleManifest;

use function Codefy\Framework\Helpers\trans;

final class AnalyticsModule implements Module
{
    public static function manifest(): ModuleManifest
    {
        return new ModuleManifest(id: 'analytics', version: '1.0.0', api: '^1.0');
    }

    public function register(ModuleContext $context): void
    {
        $context->views(__DIR__ . '/views');
        $context->route(
            'dashboard',
            '',
            ['GET'],
            [DashboardController::class, 'page'],
            'sis:reporting:run',
        );
        $context->navigation('dashboard', trans('Analytics dashboard'));
    }
}
```

The empty relative path maps to `/admin/modules/analytics/`. The route name is `module.analytics.dashboard`. Look under **Tools** in the staff workspace after signing in with workspace access and the route duty. The example uses the existing report-run duty because it serves only fictional data. Do not grant a wider group real institutional metrics merely because they can run reports.

### Render the dashboard

Save this as `src/DashboardController.php`. In a real module, inject a module application service that derives the allowed reporting scope and queries an approved read model. The tutorial deliberately does neither.

```php
<?php

declare(strict_types=1);

namespace YourOrg\EtsisAnalytics;

use Psr\Http\Message\ResponseInterface;

use function Codefy\Framework\Helpers\view;

final class DashboardController
{
    public function page(): ResponseInterface
    {
        return view('module-analytics::dashboard', [
            'enrolled' => 108,
            'availableSeats' => 120,
            'fillRate' => 90,
        ]);
    }
}
```

Save this as `src/views/dashboard.phtml`. The table has a caption and row headers so the numbers remain understandable without a chart.

```php
<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= trans_html('Analytics dashboard'); ?></title>
</head>
<body>
    <main>
        <h1><?= trans_html('Analytics dashboard'); ?></h1>
        <p><?= trans_html('Fictional data. No student records were used.'); ?></p>
        <table>
            <caption><?= trans_html('Example section capacity'); ?></caption>
            <tbody>
                <tr>
                    <th scope="row"><?= trans_html('Occupied seats'); ?></th>
                    <td><?= $this->esc((string) $enrolled); ?></td>
                </tr>
                <tr>
                    <th scope="row"><?= trans_html('Total seats'); ?></th>
                    <td><?= $this->esc((string) $availableSeats); ?></td>
                </tr>
                <tr>
                    <th scope="row"><?= trans_html('Seat fill rate'); ?></th>
                    <td><?= $this->esc((string) $fillRate); ?>%</td>
                </tr>
            </tbody>
        </table>
        <p><a href="/admin/"><?= trans_html('Back to campus workspace'); ?></a></p>
    </main>
</body>
</html>
```

## Install it locally

1. Validate the package with `composer validate --strict` in the module directory.
2. In the **etSIS root**, add the development repository and require the package. The repository entry belongs in the consuming project's Composer configuration. Keep this local path out of institutional deployments.

   ```sh
   composer config repositories.analytics-dev path ../etsis-analytics
   composer require 'your-org/etsis-analytics:@dev'
   ```

3. In `config/modules.php`, add `\YourOrg\EtsisAnalytics\AnalyticsModule::class` to `packages`, leaving existing entry points intact.
4. Run the checks below. The first lists registered packages under the current configuration. The second checks enablement for that shell process without changing your web environment. If you already enable other modules, include their IDs in the list.

   ```sh
   php codex sis:modules --json
   SIS_ENABLED_MODULES=analytics php codex sis:modules --json
   ```

5. Add `analytics` to the site's comma-separated `SIS_ENABLED_MODULES` setting. Reload long-running PHP processes using the same configuration. Sign in and visit `/admin/modules/analytics/`. Expect a page labeled as fictional with a 90% seat fill rate. The tutorial does not require `php codex migrate`.

If the package is missing from the list, check the Composer autoload map and host entry point first. If it is listed but inactive, check the deployment's environment, platform and module API compatibility, and dependency enablement. If the route works for one user but not another, check workspace access and the route duty before changing code. A navigation link is never a substitute for a route or data authorization check.

## Choose an extension point

| If you want to… | Use | What to know |
| --- | --- | --- |
| Add a page or JSON endpoint | `route()` | Pass a controller class and method and an explicit duty. Use `api: true` for `/sis/ui/modules/{id}/…`. Keep reads on GET and preserve host CSRF on mutations. |
| Add a workspace link | `navigation()` | Link to a static module GET route. The host checks the duty even if a filter changes link ordering. |
| Inject a service | `singleton()` | Register a module-owned service, then inject it into a controller. Do not store a request actor or authorization results in a long-lived singleton. |
| Ship CSS or JavaScript | `asset()` or `ModuleRuntime::assetUrl()` | The URL helper does not publish files. Deploy reviewed static files under `public/assets/modules/{id}/`. Use self-hosted assets consistent with the content security policy. |
| Run a maintenance task | `command()` | Register a Codefy `ConsoleCommand` subclass named `module:{id}:…`. Scheduling, worker authorization, and safe retries are separate concerns. |
| Add schema | `ModuleManifest::migrations` | Declare absolute paths and use ordinary Codefy migrations. Keep registration free of schema changes and use the [deployment sequence](module-distribution.md#deploy-an-install-or-upgrade). |

### Actions, filters and PSR-14

- **Action** when callers announce a point and ignore returned values. Register with `$context->action('module.analytics.example-ready', $listener)` and emit through the injected `ModuleHooks::doAction()` instance method. Document the argument types and when the action fires.
- **Filter** when callers explicitly offer a value for transformation. Register with `$context->filter('module.analytics.title', $listener)`. Call `applyFilters('module.analytics.title', $title)` on the injected `ModuleHooks` instance. Every callback must return the documented value type. Escape a filtered title on output. Do not make authorization, suppression thresholds, or official totals filterable.
- **PSR-14 event** when producers and listeners should share a typed contract. Register with `$context->listen(ModulesReady::class, $listener)` (the host event lives in `Application\Modules`). For a module-owned notification, inject `Psr\EventDispatcher\EventDispatcherInterface` and call `dispatch($event)` using your own typed event object. Declare the PSR interface package if your package imports it.

Named actions and filters run lower priorities first, with registration order breaking ties. The Qubus PSR-14 listener provider runs higher priorities first. Do not rely on listener order for correctness. Custom hooks have no effect until a producer calls them. See [the available host hooks](../modules.md#actions-filters-and-typed-events) before assuming a workflow emits one.

Registration and readiness are not one-time install jobs. Keep them free of external calls and business writes. Synchronous callbacks are not a durable queue, a transaction, or an after-commit guarantee. Never put raw journal payloads or sensitive student attributes on a general-purpose extension point.

## Turn the example into institutional analytics

First agree on the metric with its institutional owner. A polished dashboard can still be wrong if people read the same KPI in different ways.

| KPI | Define before coding | Show to readers |
| --- | --- | --- |
| Seat fill rate | Eligible occupied seats divided by capacity for the **same** sections and effective time. Decide whether held seats, cross-listed capacity, and waitlists count. Return unavailable when the denominator is zero. | Numerator and denominator, included sections, as-of time, and source freshness. |
| Census enrollment | Distinct students in an approved census population. Define the term, census cutoff, how corrections are handled, and which scope the viewer may see. | Census date, definition or snapshot version, and whether the result is provisional or official. A live enrollment count is not a census result. |
| Retention rate | Eligible prior-cohort students who satisfy a defined follow-up condition divided by the approved starting cohort. Document exclusions and missing records. | Both cohort periods, definition version, limitations, and a separate suppressed or unavailable state. |

Build a reviewed read model or use approved reporting services for the data. Start with the existing [Report Studio access and sharing model](../backend-workspace.md#relational-report-studio) and the [event-sourcing architecture](../event-sourcing-architecture.md). Do not query or export raw protected event streams. Preserve retained dates and definitions so a historical report cannot silently change when today's catalog or policy changes.

Apply the user's institution and authorized program, campus, or cohort scope before aggregation. Validate any filter or drilldown against that same scope, including direct URLs and API calls. Apply small-cohort suppression to derived totals, comparisons, filters, tooltips, and exports as applicable. Repeated or overlapping queries can reveal a suppressed count by subtraction. Agree on a threshold and disclosure strategy with the institution. An export or scheduled delivery needs its own authorization, retention, and review.

Keep responses private and out of browser storage. If you add a server-side cache, key it by authorized scope, definition version, filters, and snapshot, and check authority before serving a hit. Avoid transmitting student data to external charting or telemetry services. Keep the table or equivalent text when adding a chart. Test keyboard access, visible focus, contrast, narrow layouts, and status messages for loading, stale, suppressed, and unavailable data.

## Test the complete workflow

- [ ] On a clean supported host, Composer installs the package and the module catalog accepts the entry point, manifest, and explicitly enabled dependencies.
- [ ] Disabled means no module route, navigation, command, or listener contribution. Re-enabling works without rerunning business work. Migration registration and public static files are separate.
- [ ] Signed-out and unauthorized requests cannot read data through links, direct URLs, JSON, exports, or guessed parameters. Scope revocation blocks subsequent reads, including cache hits. Mutations fail without valid CSRF.
- [ ] Authorized requests work with fictional fixtures. Test zero denominators, empty and incomplete sources, deduplication, multiple term definitions, scope changes, boundary dates, and small-cohort suppression before using real records.
- [ ] Private responses retain no-store and exclude debug data. Logs and audits contain approved metadata rather than row data or secrets.
- [ ] A keyboard user can reach all controls and understand results without color or a visual chart. Run a narrow-screen check.
- [ ] If there is a migration, verify fresh install, supported database drivers, upgrade with retained data, and the documented recovery path in staging.

The repository's [module bootstrap integration test](../../tests/Integration/ModuleBootstrapTest.php) and [browser extension journey](../../tests/Browser/module-extension-journey.spec.cjs) show how etSIS verifies the host contract. Adapt those patterns to exercise your own permissions and data boundaries.
