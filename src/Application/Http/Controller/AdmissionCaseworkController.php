<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\SaveAdmissionCaseworkCommand;
use Domain\Admissions\Command\SaveCaseworkPresetCommand;
use Domain\Admissions\Query\AdmissionApplicantQuery;
use Domain\Admissions\Query\AdmissionCaseworkQuery;
use Domain\Admissions\Query\AdmissionCaseworkQueueQuery;
use Domain\Admissions\Query\CaseworkAssigneesQuery;
use Domain\Admissions\Query\CaseworkPresetQuery;
use Domain\Admissions\Query\CaseworkPresetsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionCaseworkController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionCaseworkQuery(new EntityId($id))));
    }

    public function applicant(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionApplicantQuery(new EntityId($id))));
    }

    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new SaveAdmissionCaseworkCommand(
            new EntityId($id),
            $this->values($request),
            $f->integer('version'),
            $f->text('claim', 20),
            $f->optionalId('assignee_id'),
            $f->optionalId('assignee_person_id'),
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function queue(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $due = $f->search('due', 1);
        if (!in_array($due, ['', '0', '1'], true)) {
            throw new InvalidArgumentException('Choose all or due follow-ups.');
        }
        return new JsonResponse($this->queries->execute(new AdmissionCaseworkQueueQuery(
            $f->search('scope', 20) ?: 'all',
            $due === '1',
            $f->optionalId('after'),
        )));
    }

    public function assignees(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new CaseworkAssigneesQuery(
            $f->search('search', 80),
            $f->optionalId('after'),
        )));
    }

    public function presets(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new CaseworkPresetsQuery(
            $f->id('application_id'),
            $f->search('search', 80),
            $f->optionalId('after'),
        )));
    }

    public function preset(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CaseworkPresetQuery(new EntityId($id))));
    }

    public function savePreset(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new SaveCaseworkPresetCommand(
            new EntityId($id),
            $this->values($request),
            FormInput::from($request)->integer('version'),
        ));
        return new JsonResponse(['status' => 'saved', 'new_id' => EntityId::generate()->value]);
    }

    /** @return array<string,mixed> */
    private function values(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['values'] ?? null)) {
            throw new InvalidArgumentException('Supply the working checklist values.');
        }
        return $body['values'];
    }
}
