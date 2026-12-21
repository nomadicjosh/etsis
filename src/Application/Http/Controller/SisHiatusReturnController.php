<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\ReturnFromHiatusCommand;
use Domain\Student\Query\CommittedHiatusReturnQuery;
use Domain\Student\Query\HiatusReturnQuery;
use Domain\Student\Query\ReviewHiatusReturnQuery;
use Domain\Student\ValueObject\HiatusReturnPlan;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisHiatusReturnController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $id,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new ReviewHiatusReturnQuery(
                new EntityId($student),
                new EntityId($id),
                FormInput::from($request)->date("return_on"),
            )),
        );
    }

    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $plan = new HiatusReturnPlan(
            $f->id("operation_id"),
            $f->date("return_on"),
            $f->text("revision", 64),
            $f->requiredBoolean("reactivate"),
            $f->text("review_token", 8192),
        );
        $this->commands->execute(new ReturnFromHiatusCommand(
            new EntityId($student),
            new EntityId($id),
            $plan,
            $f->bodyText("note"),
        ));
        return new JsonResponse(
            $this->queries->execute(new CommittedHiatusReturnQuery(
                new EntityId($student),
                new EntityId($id),
                $plan->operation,
            )),
            201,
        );
    }

    public function show(
        string $student,
        string $id,
        string $operation,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new HiatusReturnQuery(
                new EntityId($student),
                new EntityId($id),
                new EntityId($operation),
            )),
        );
    }
}
