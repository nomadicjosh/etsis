<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\MatriculateStudentCommand;
use Domain\Admissions\Query\MatriculationHistoryQuery;
use Domain\Admissions\Query\MatriculationReceiptQuery;
use Domain\Admissions\Query\MatriculationReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMatriculationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new MatriculationReviewQuery(
            new EntityId($id),
            FormInput::from($request)->bodyText("reason"),
        )));
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 100000);
        $this->commands->execute(new MatriculateStudentCommand($application, $token));
        return new JsonResponse(
            $this->queries->execute(new MatriculationReceiptQuery($application, $token)),
            201,
        );
    }

    public function history(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new MatriculationHistoryQuery(new EntityId($id))));
    }
}
