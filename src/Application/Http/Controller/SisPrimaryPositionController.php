<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\HumanResources\Command\ConfirmPrimaryPositionCommand;
use Domain\HumanResources\Command\ConfirmPrimaryPositionScheduleCommand;
use Domain\HumanResources\Query\PrimaryPositionHistoryQuery;
use Domain\HumanResources\Query\PrimaryPositionQuery;
use Domain\HumanResources\Query\PrimaryPositionScheduleReceiptQuery;
use Domain\HumanResources\Query\ReviewPrimaryPositionQuery;
use Domain\HumanResources\Query\ReviewPrimaryPositionScheduleQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisPrimaryPositionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function get(string $employee): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PrimaryPositionQuery(new EntityId($employee))));
    }
    public function review(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewPrimaryPositionQuery(
            new EntityId($employee),
            $f->id("operation_id"),
            $f->integer("version"),
            $f->optionalId("position_id"),
            $f->optionalInteger("position_version"),
            $f->bodyText("reason"),
        )));
    }
    public function confirm(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new ConfirmPrimaryPositionCommand(
            new EntityId($employee),
            $f->id("operation_id"),
            $f->integer("version"),
            $f->optionalId("position_id"),
            $f->optionalInteger("position_version"),
            $f->bodyText("reason"),
            $f->text("review_token", 8192),
        ));
        return new JsonResponse(["status" => "saved"]);
    }
    public function history(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new PrimaryPositionHistoryQuery(
            new EntityId($employee),
            $f->optionalInteger("after") ?? 0,
            $f->optionalInteger("through_version"),
        )));
    }

    public function reviewSchedule(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewPrimaryPositionScheduleQuery(
            new EntityId($employee),
            $f->id('operation_id'),
            $f->integer('version'),
            $f->text('action', 16),
            $f->optionalId('position_id'),
            $f->optionalInteger('position_version'),
            $f->optionalText('effective_on', 10),
            $f->bodyText('reason')
        )));
    }

    public function confirmSchedule(ServerRequest $request, string $employee): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($employee),
            $f->id('operation_id'),
            $f->integer('version'),
            $f->text('action', 16),
            $f->optionalId('position_id'),
            $f->optionalInteger('position_version'),
            $f->optionalText('effective_on', 10),
            $f->bodyText('reason'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new ConfirmPrimaryPositionScheduleCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new PrimaryPositionScheduleReceiptQuery(...$arguments)));
    }
}
