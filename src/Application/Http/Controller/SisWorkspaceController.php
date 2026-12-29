<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\Framework\Auth\Gate;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Workspace\Query\OperationsConsoleAvailableQuery;
use Domain\Workspace\Query\WorkspaceCapabilitiesQuery;
use Domain\Workspace\Query\WorkspaceDashboardQuery;
use Domain\Workspace\Query\WorkspaceMeQuery;
use Domain\Workspace\Query\WorkspacePersonQuery;
use Domain\Workspace\Query\WorkspaceRecordsQuery;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Psr7Router;

use function Codefy\Framework\Helpers\view;

final readonly class SisWorkspaceController
{
    public function __construct(
        private QueryBus $queries,
        private Gate $gate,
        private Psr7Router $router,
        private \Application\Modules\ModuleRuntime $modules,
        private \Application\Aid\PellFeature $pell,
    ) {
    }

    public function dashboard(): ResponseInterface
    {
        return $this->page('overview');
    }

    public function page(string $section): ResponseInterface
    {
        $sections = ['overview', 'people', 'registration', 'holds', 'students', 'applications', 'courses', 'sections',
            'programs', 'terms',
            'rooms', 'buildings', 'bookings', 'bookingcategories', 'calendar',
            'employees', 'timesheets', 'accounts', 'journals',
            'reports', 'campaigns',
            'sharedreports', 'grades', 'teaching', 'billing', 'ledger', 'institutions', 'external', 'equivalencies',
            'transcripts', 'portal', 'forms', 'imports', 'rules', 'access', 'sso', 'institution', 'securitynotices',
            'advisingretention', 'documentretention', 'pell', 'moodle',
            'operations',
            'apply'];
        if (!in_array($section, $sections, true)) {
            throw new InvalidArgumentException('Unknown workspace.');
        }
        $permissions = $this->queries->execute(new WorkspaceCapabilitiesQuery());
        $pellEnabled = $this->pell->enabled();
        if (!$pellEnabled) {
            // Pell settings and federal exchange tools disappear with their duties.
            $permissions = array_values(array_filter(
                $permissions,
                static fn(string $p): bool => !\Application\Aid\PellFeature::owns($p),
            ));
        }
        if ($section === 'holds' && !in_array('sis:restrictions:manage', $permissions, true)) {
            throw new AccessDeniedException('Hold-management permission is required.');
        }
        if ($section === 'calendar' && !in_array('sis:scheduling:manage', $permissions, true)) {
            throw new AccessDeniedException('Scheduling permission is required.');
        }
        if ($section === 'moodle' && !in_array('sis:moodle:manage', $permissions, true)) {
            throw new AccessDeniedException('Moodle administration permission is required.');
        }
        if ($section === 'sso' && !in_array('admin:sso:configure', $permissions, true)) {
            throw new AccessDeniedException();
        }
        if ($section === 'institution' && !in_array('admin:institution:configure', $permissions, true)) {
            throw new AccessDeniedException();
        }
        if ($section === 'securitynotices' && !in_array('admin:security-notices:review', $permissions, true)) {
            throw new AccessDeniedException();
        }
        if (
            $section === 'advisingretention'
            && array_intersect(['sis:advising:retention', 'sis:advising:legal-hold'], $permissions) === []
        ) {
            throw new AccessDeniedException();
        }
        if (
            $section === 'documentretention'
            && array_diff(['sis:admissions:manage', 'sis:admissions:documents:retain'], $permissions) !== []
        ) {
            throw new AccessDeniedException();
        }
        if ($section === 'pell' && !in_array('admin:pell:configure', $permissions, true)) {
            throw new AccessDeniedException();
        }
        $consoleAvailable = $this->queries->execute(new OperationsConsoleAvailableQuery());
        if ($section === 'operations' && !$consoleAvailable) {
            throw new AccessDeniedException();
        }
        $user = $this->gate->current();

        return view('framework::backend/workspace/index', [
            'consoleAvailable' => $consoleAvailable,
            'pellEnabled' => $pellEnabled,
            'moduleNavigation' => $this->modules->navigation(
                fn(string $permission): bool => $this->gate->can($permission)
            ),
            'title' => 'etsis · Campus workspace', 'section' => $section, 'permissions' => $permissions,
            'loginUrl' => $this->router->url('auth.login'),
            'displayName' => is_object($user) && is_string($user->first_name ?? null) ? $user->first_name : 'there',
        ])->withHeader('Cache-Control', 'private, no-store, max-age=0')
            ->withHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; "
                . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; "
                . "font-src 'self'; "
                . "connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    }

    public function metrics(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WorkspaceDashboardQuery()));
    }

    public function records(ServerRequest $request, string $dataset): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_string($body['search'] ?? '') || !is_string($body['after'] ?? '')) {
            throw new InvalidArgumentException('Invalid workspace filter.');
        }
        $after = $body['after'] ?? '';

        return new JsonResponse($this->queries->execute(new WorkspaceRecordsQuery(
            $dataset,
            $body['search'] ?? '',
            $after === '' ? null : new EntityId($after)
        )));
    }

    public function me(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WorkspaceMeQuery()));
    }

    public function person(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WorkspacePersonQuery(new EntityId($id))));
    }
}
