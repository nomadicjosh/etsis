<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\HumanResources\Command\ConfirmEmploymentDatesCommand;
use Domain\HumanResources\Query\EmploymentDatesQuery;
use Domain\HumanResources\Query\ReviewEmploymentDatesQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisEmploymentDatesController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function get(string $employee): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EmploymentDatesQuery(new EntityId($employee))));
    }
    public function review(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewEmploymentDatesQuery(
            new EntityId($employee),
            $f->id('period_id'),
            $f->integer('version'),
            $f->text('from', 10),
            $f->optionalText('through', 10),
            $f->requiredBoolean('voided'),
            $f->bodyText('reason')
        )));
    }
    public function confirm(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new ConfirmEmploymentDatesCommand(
            new EntityId($employee),
            $f->id('period_id'),
            $f->integer('version'),
            $f->text('from', 10),
            $f->optionalText('through', 10),
            $f->requiredBoolean('voided'),
            $f->bodyText('reason'),
            $f->text('position_revision', 64)
        ));
        return new JsonResponse(['status' => 'saved']);
    }
}
