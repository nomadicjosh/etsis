<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\DecideAdmissionCommand;
use Domain\Admissions\Query\AdmissionDecisionHistoryQuery;
use Domain\Admissions\Query\AdmissionDecisionReceiptQuery;
use Domain\Admissions\Query\AdmissionDecisionReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisAdmissionDecisionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $decision = $f->text("decision", 10);
        if (!in_array($decision, ["accept", "reject"], true)) {
            throw new ValidationException([
                ["field" => "decision", "message" => trans("Choose acceptance or rejection.")],
            ]);
        }
        return new JsonResponse($this->queries->execute(new AdmissionDecisionReviewQuery(
            application: new EntityId($id),
            accept: $decision === "accept",
            reason: $f->bodyText("reason"),
            documents: $f->values("documents", 10),
        )));
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 100000);
        $this->commands->execute(new DecideAdmissionCommand($application, $token));
        return new JsonResponse($this->queries->execute(new AdmissionDecisionReceiptQuery($application, $token)));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionDecisionHistoryQuery(
            new EntityId($id),
            FormInput::from($request)->optionalText("cursor", 10000),
        )));
    }

    public function history(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionDecisionHistoryQuery(new EntityId($id))));
    }
}
