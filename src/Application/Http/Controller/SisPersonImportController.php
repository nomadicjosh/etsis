<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Import\Command\StageImportReviewCommand;
use Domain\Import\Command\SubmitImportReviewCommand;
use Domain\Import\Query\PreviewPersonImportQuery;
use Domain\Import\Query\StagedImportReviewQuery;
use Domain\Import\Query\SubmittedImportReviewQuery;
use Domain\Import\ValueObject\ImportReviewSecret;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisPersonImportController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function preview(
        #[\SensitiveParameter] ServerRequest $request,
    ): ResponseInterface {
        $body = $request->getParsedBody();
        $mapping = is_array($body) ? $body["mapping"] ?? [] : [];
        if (!is_array($mapping)) {
            throw new InvalidArgumentException(
                trans("Choose the person field mapping."),
            );
        }
        foreach ($mapping as $field => $index) {
            if (!is_string($field) || !is_int($index)) {
                throw new InvalidArgumentException(
                    trans(
                        "Choose valid CSV columns for all three person fields.",
                    ),
                );
            }
        }
        $delimiter = $body["delimiter"] ?? ",";
        $reason = $body["reason"] ?? "";
        if (
            !is_string($delimiter) ||
            !is_string($reason) ||
            mb_strlen($reason) > 500
        ) {
            throw new InvalidArgumentException(
                trans("Provide an import reason up to 500 characters."),
            );
        }
        $csv = $body["csv"] ?? null;
        if (!is_string($csv)) {
            throw new InvalidArgumentException(
                trans("Choose a UTF-8 people CSV up to 2 MB."),
            );
        }
        $preview = $this->queries->execute(new PreviewPersonImportQuery($csv, $mapping, $delimiter, $reason));
        $id = EntityId::generate();
        $secret = ImportReviewSecret::generate();
        $this->commands->execute(new StageImportReviewCommand(
            $id,
            $secret,
            "people",
            ["csv" => $csv, "mapping" => $mapping, "delimiter" => $delimiter, "reason" => $reason],
            $preview,
        ));
        return new JsonResponse(
            $this->queries->execute(new StagedImportReviewQuery($id, $secret, "people", $preview)),
        );
    }

    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
    ): ResponseInterface {
        $token = FormInput::from($request)->text("review_token", 4096);
        $this->commands->execute(new SubmitImportReviewCommand($token));
        return new JsonResponse($this->queries->execute(new SubmittedImportReviewQuery($token)));
    }
}
