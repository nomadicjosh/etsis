<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicRecord\Command\ResolveGradeChangeCommand;
use Domain\AcademicRecord\Command\SaveGradeChangePolicyCommand;
use Domain\AcademicRecord\Query\GradeChangePolicyQuery;
use Domain\AcademicRecord\Query\GradeChangeRequestQuery;
use Domain\AcademicRecord\Query\GradeChangeRequestsQuery;
use Domain\AcademicRecord\Query\GradeChangeResolutionReceiptQuery;
use Domain\AcademicRecord\Query\GradeChangeReviewQuery;
use Domain\AcademicRecord\Query\ResolvedGradeChangeQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisGradeChangeController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new GradeChangeRequestsQuery(FormInput::from($request)->optionalId("after"))),
        );
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradeChangeRequestQuery(new EntityId($id))));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new GradeChangeReviewQuery(
                new EntityId($id),
                $f->text("outcome", 12),
                $f->bodyText("reason"),
            )),
        );
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $requestId = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 65536);
        $this->commands->execute(new ResolveGradeChangeCommand($requestId, $token));
        return new JsonResponse($this->queries->execute(new ResolvedGradeChangeQuery($requestId, $token)));
    }

    public function decisionReceipt(string $id, string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new GradeChangeResolutionReceiptQuery(new EntityId($id), new EntityId($reference)),
        ));
    }

    public function policy(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradeChangePolicyQuery()));
    }

    public function savePolicy(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(
            new SaveGradeChangePolicyCommand($f->text("mode", 8), $f->integer("revision", 0, 2000000000)),
        );
        return new JsonResponse($this->queries->execute(new GradeChangePolicyQuery()));
    }
}
