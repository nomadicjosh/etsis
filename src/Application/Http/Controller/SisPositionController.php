<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\HumanResources\Command\AssignEmployeePositionCommand;
use Domain\HumanResources\Command\EndEmployeePositionCommand;
use Domain\HumanResources\Command\VoidEmployeePositionCommand;
use Domain\HumanResources\Query\EmployeePositionQuery;
use Domain\HumanResources\Query\EmployeePositionsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisPositionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function page(ServerRequest $request, string $employee): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EmployeePositionsQuery(
            new EntityId($employee),
            FormInput::from($request)->optionalId('after')
        )));
    }
    public function get(string $employee, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new EmployeePositionQuery(new EntityId($employee), new EntityId($id))
        ));
    }
    public function assign(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = $f->id('id');
        $this->commands->execute(new AssignEmployeePositionCommand(
            employee: new EntityId($employee),
            id: $id,
            job: $f->id('job_id'),
            jobVersion: $f->integer('job_version'),
            gradeVersion: $f->optionalInteger('grade_version'),
            from: $f->text('valid_from', 10),
            through: $f->optionalText('valid_through', 10),
            rateMinor: $f->optionalInteger('rate_minor'),
            weeklyMinutes: $f->optionalInteger('weekly_minutes'),
            reason: $f->bodyText('reason'),
            replaces: $f->optionalId('replaces_id'),
            replacedVersion: $f->optionalInteger('replaced_version')
        ));
        return new JsonResponse(['id' => $id->value], 201);
    }
    public function end(ServerRequest $request, string $employee, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new EndEmployeePositionCommand(
            new EntityId($employee),
            new EntityId($id),
            $f->integer('version'),
            $f->optionalText('valid_through', 10),
            $f->bodyText('reason')
        ));
        return new JsonResponse(['status' => 'saved']);
    }
    public function void(ServerRequest $request, string $employee, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new VoidEmployeePositionCommand(
            new EntityId($employee),
            new EntityId($id),
            $f->integer('version'),
            $f->requiredBoolean('voided'),
            $f->bodyText('reason')
        ));
        return new JsonResponse(['status' => 'saved']);
    }
}
