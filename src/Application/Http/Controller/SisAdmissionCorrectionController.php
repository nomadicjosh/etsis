<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\CorrectAdmissionDecisionCommand;
use Domain\Admissions\Query\AdmissionCorrectionReceiptQuery;
use Domain\Admissions\Query\AdmissionCorrectionReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisAdmissionCorrectionController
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
        return new JsonResponse($this->queries->execute(new AdmissionCorrectionReviewQuery(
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
        $this->commands->execute(new CorrectAdmissionDecisionCommand($application, $token));
        return new JsonResponse($this->queries->execute(new AdmissionCorrectionReceiptQuery($application, $token)));
    }
}
