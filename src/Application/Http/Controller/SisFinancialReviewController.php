<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\Command\ChangeFinancialReviewCommand;
use Domain\Finance\Command\RequestFinancialReviewCommand;
use Domain\Finance\Query\ChangedFinancialReviewQuery;
use Domain\Finance\Query\FinancialReviewAccountsQuery;
use Domain\Finance\Query\FinancialReviewChangeReceiptQuery;
use Domain\Finance\Query\FinancialReviewHistoryQuery;
use Domain\Finance\Query\FinancialReviewProgressQuery;
use Domain\Finance\Query\FinancialReviewQuery;
use Domain\Finance\Query\FinancialReviewsQuery;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\PostingReference;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisFinancialReviewController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function request(string $student, string $id): ResponseInterface
    {
        $studentId = new EntityId($student);
        $hiatus = new EntityId($id);
        $this->commands->execute(new RequestFinancialReviewCommand($studentId, $hiatus));
        $review = $this->queries->execute(new FinancialReviewProgressQuery($studentId, $hiatus))
        ?? throw new RecordNotFoundException(trans('No finance review was found for this case.'));
        return new JsonResponse($review, 201);
    }

    public function progress(string $student, string $id): ResponseInterface
    {
        return new JsonResponse([
            "review" => $this->queries->execute(
                new FinancialReviewProgressQuery(new EntityId($student), new EntityId($id)),
            ),
        ]);
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new FinancialReviewsQuery($f->optionalText("status", 24), $f->optionalId("after"))),
        );
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new FinancialReviewQuery(new EntityId($id))));
    }

    public function change(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->decision($request, $id, function (array $arguments): array {
            $this->commands->execute(new ChangeFinancialReviewCommand(...$arguments));
            return $this->queries->execute(new ChangedFinancialReviewQuery(...$arguments));
        });
    }

    public function receipt(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->decision(
            $request,
            $id,
            fn(array $arguments): array => $this->queries->execute(
                new FinancialReviewChangeReceiptQuery(...$arguments),
            ),
        );
    }

    private function decision(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        callable $handle,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        $postings = is_array($body) ? $body["postings"] ?? [] : [];
        if (!is_array($postings) || !array_is_list($postings) || count($postings) > 10) {
            throw new ValidationException([
                ["field" => "postings", "message" => trans("Link at most ten existing entries.")],
            ]);
        }
        $references = [];
        if ($postings !== []) {
            $references = array_map(
                static fn(FormInput $p): PostingReference => new PostingReference(
                    new AccountId($p->id("account_id")->value),
                    $p->id("operation_id"),
                    $p->integer("position", 1),
                ),
                $f->items("postings", 10),
            );
        }
        $operation = $f->id("operation_id");
        $result = $handle([
            'id' => new EntityId($id),
            'operation' => $operation,
            'version' => $f->integer("version"),
            'action' => $f->text("action", 24),
            'note' => $f->bodyText("note"),
            'postings' => $references,
        ]);
        return new JsonResponse($result + ["operation_id" => $operation->value]);
    }

    public function accounts(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new FinancialReviewAccountsQuery(new EntityId($id), FormInput::from($request)->optionalId("after")),
            ),
        );
    }

    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new FinancialReviewHistoryQuery(new EntityId($id), FormInput::from($request)->optionalId("after")),
            ),
        );
    }
}
