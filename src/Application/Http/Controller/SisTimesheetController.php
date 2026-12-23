<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\HumanResources\Command\AddEmployeeCommand;
use Domain\HumanResources\Command\DecideTimeEntryCommand;
use Domain\HumanResources\Command\EditEmployeeCommand;
use Domain\HumanResources\Command\SubmitTimeCommand;
use Domain\HumanResources\Query\AddedEmployeeQuery;
use Domain\HumanResources\Query\EmployeeHistoryQuery;
use Domain\HumanResources\Query\EmployeeProfileQuery;
use Domain\HumanResources\Query\SubmittedTimeQuery;
use Domain\HumanResources\Query\TimeEntriesQuery;
use Domain\HumanResources\Query\TimeEntryQuery;
use Domain\HumanResources\Query\TimesheetWeekQuery;
use Domain\HumanResources\Query\WorkPositionsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTimesheetController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function employee(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [EntityId::generate(), $f->id('person_id'), $f->text('job_title')];
        $this->commands->execute(new AddEmployeeCommand(...$arguments));

        return new JsonResponse($this->queries->execute(new AddedEmployeeQuery(...$arguments)), 201);
    }

    public function submit(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            $f->id('employee_id'),
            $f->instant('starts_at'),
            $f->instant('ends_at'),
            $f->id('operation_id'),
            $f->optionalId('position_id'),
            $f->optionalInteger('position_version'),
        ];
        $this->commands->execute(new SubmitTimeCommand(...$arguments));

        return new JsonResponse($this->queries->execute(new SubmittedTimeQuery(...$arguments)), 201);
    }

    public function workPositions(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new WorkPositionsQuery(
            new EntityId($id),
            $f->instant('starts_at'),
            $f->instant('ends_at')
        )));
    }

    public function decide(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        $reason = is_array($body) && isset($body['exception_reason']) && $body['exception_reason'] !== ''
        ? $f->bodyText('exception_reason') : null;
        $this->commands->execute(new DecideTimeEntryCommand(
            new EntityId($id),
            $f->requiredBoolean('approve'),
            $f->integer('version'),
            $f->optionalText('review_revision', 64),
            $reason
        ));

        return new JsonResponse(['status' => 'decided']);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TimeEntryQuery(new EntityId($id))));
    }

    public function employeeProfile(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EmployeeProfileQuery(new EntityId($id))));
    }

    public function editEmployee(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new EditEmployeeCommand(
            new EntityId($id),
            $f->text('job_title'),
            $f->requiredBoolean('active'),
            $f->text('revision', 64),
            $f->bodyText('reason')
        ));

        return new JsonResponse(['status' => 'saved']);
    }

    public function entries(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TimeEntriesQuery(
            new EntityId($id),
            FormInput::from($request)->optionalId('after')
        )));
    }

    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EmployeeHistoryQuery(
            new EntityId($id),
            $input->optionalInteger('after') ?? 0,
            $input->optionalInteger('through_version')
        )));
    }

    public function week(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TimesheetWeekQuery(
            new EntityId($id),
            FormInput::from($request)->optionalText('week', 10)
        )));
    }
}
