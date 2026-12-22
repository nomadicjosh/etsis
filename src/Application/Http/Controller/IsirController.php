<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\RecordIsirDecisionCommand;
use Domain\Aid\Query\IsirApplicationQuery;
use Domain\Aid\Query\IsirApplicationsQuery;
use Domain\Aid\Query\PersonIsirConflictsQuery;
use Domain\Aid\Query\RecordedIsirDecisionQuery;
use Domain\Aid\Query\ReviewIsirDecisionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class IsirController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private \Application\View\ActorNames $names,
    ) {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
    public function index(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->queries->execute(
            new IsirApplicationsQuery(new FormInput($request->getQueryParams())->optionalId('after')),
        ));
    }
    public function person(ServerRequest $request, string $person): ResponseInterface
    {
        return $this->json($this->queries->execute(new PersonIsirConflictsQuery(
            new EntityId($person),
            new FormInput($request->getQueryParams())->optionalId('after')
        )));
    }

    public function show(string $id): ResponseInterface
    {
        $record = $this->queries->execute(new IsirApplicationQuery(new EntityId($id)));
        if (is_array($record['history'] ?? null)) {
            $record['history'] = $this->names->attach($record['history']);
        }
        return $this->json($record);
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->queries->execute(new ReviewIsirDecisionQuery(
            new EntityId($id),
            $f->integer('version'),
            $f->text('action', 16),
            $f->text('choice', 191),
            $f->bodyText('reason'),
            $f->boolean('verified')
        )));
    }
    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $values = [
            new EntityId($id),
            $f->integer('version'),
            $f->text('action', 16),
            $f->text('choice', 191),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
            $f->boolean('verified'),
        ];
        $this->commands->execute(new RecordIsirDecisionCommand(...$values));
        return $this->json($this->queries->execute(new RecordedIsirDecisionQuery(...$values)));
    }
}
