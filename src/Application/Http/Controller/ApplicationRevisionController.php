<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\CommitApplicationAnswersCommand;
use Domain\Admissions\Query\ApplicationAnswerReceiptQuery;
use Domain\Admissions\Query\ApplicationAnswerReviewQuery;
use Domain\Admissions\Query\ApplicationAnswersQuery;
use Domain\Admissions\Query\CommittedApplicationAnswersQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ApplicationRevisionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function current(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->view($request, $id, false);
    }
    public function mine(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->view($request, $id, true);
    }
    private function view(
        ServerRequest $request,
        string $id,
        bool $mine,
    ): ResponseInterface {
        $q = $request->getQueryParams();
        return new JsonResponse(
            $this->queries->execute(new ApplicationAnswersQuery(
                new EntityId($id),
                $mine,
                new FormInput($q)->optionalId("revision_id"),
                ($q["original"] ?? null) === "1",
                $mine ? FormInput::profileOwner($request) : null,
            )),
        );
    }
    public function review(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->preview($request, $id, false);
    }
    public function reviewMine(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->preview($request, $id, true);
    }
    private function preview(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        bool $mine,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        return new JsonResponse(
            $this->queries->execute(new ApplicationAnswerReviewQuery(
                new EntityId($id),
                $f->text("action", 10),
                [
                    "answers" => $body["answers"] ?? null,
                    "reason" => $body["reason"] ?? null,
                    "instructions" => $body["instructions"] ?? null,
                ],
                $mine,
            )),
        );
    }
    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->lookup($request, $id, false);
    }

    public function receiptMine(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->lookup($request, $id, true);
    }

    private function lookup(ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $receipt = $this->queries->execute(new ApplicationAnswerReceiptQuery(
            new EntityId($id),
            FormInput::from($request)->text('reference', 53),
            $mine,
        ));
        return new JsonResponse(['receipt' => $receipt], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->confirm($request, $id, false);
    }
    public function commitMine(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->confirm($request, $id, true);
    }
    private function confirm(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        bool $mine,
    ): ResponseInterface {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 1000000);
        $this->commands->execute(new CommitApplicationAnswersCommand($application, $token, $mine));
        return new JsonResponse(
            $this->queries->execute(new CommittedApplicationAnswersQuery($application, $token, $mine)),
        );
    }
}
