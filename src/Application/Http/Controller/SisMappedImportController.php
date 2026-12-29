<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Import\Command\StageImportReviewCommand;
use Domain\Import\Command\SubmitImportReviewCommand;
use Domain\Import\Enum\CatalogImportTarget;
use Domain\Import\Query\PreviewMappedImportQuery;
use Domain\Import\Query\StagedImportReviewQuery;
use Domain\Import\Query\SubmittedImportReviewQuery;
use Domain\Import\ValueObject\ImportReviewSecret;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMappedImportController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function preview(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $data = $this->data($request);
        $target = $data['target'] ?? 'course';
        $preview = $this->queries->execute(new PreviewMappedImportQuery(
            $data["source"],
            $data["csv"],
            $data["mapping"],
            $data["delimiter"] ?? ",",
            $data["choices"] ?? [],
            CatalogImportTarget::from($data["target"] ?? "course"),
            $data["mode"] ?? "add",
        ));
        $id = EntityId::generate();
        $secret = ImportReviewSecret::generate();
        $this->commands->execute(new StageImportReviewCommand($id, $secret, $target, $data, $preview));

        return new JsonResponse(
            $this->queries->execute(new StagedImportReviewQuery($id, $secret, $target, $preview)),
        );
    }

    public function commit(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text('review_token', 4096);
        $this->commands->execute(new SubmitImportReviewCommand($token));
        return new JsonResponse($this->queries->execute(new SubmittedImportReviewQuery($token)));
    }

    /** @return array<string, mixed> */
    private function data(#[\SensitiveParameter] ServerRequest $request): array
    {
        $data = $request->getParsedBody();
        if (
            !is_array($data) ||
            !is_string($data["source"] ?? null) ||
            !is_string($data["csv"] ?? null) ||
            !is_array($data["mapping"] ?? null) ||
            (array_key_exists("target", $data) &&
                (!is_string($data["target"]) || CatalogImportTarget::tryFrom($data["target"]) === null)) ||
            (isset($data["delimiter"]) && !is_string($data["delimiter"])) ||
            (isset($data["choices"]) && (!is_array($data["choices"]) || !array_is_list($data["choices"]))) ||
            (isset($data["mode"]) && !in_array($data["mode"], ["add", "update"], true))
        ) {
            throw new InvalidArgumentException("CSV and mapping are required.");
        }
        foreach ($data["mapping"] as $key => $value) {
            if (!is_string($key) || !is_int($value)) {
                throw new InvalidArgumentException("A field mapping is invalid.");
            }
        }

        return array_intersect_key($data, array_flip([
            "source", "csv", "mapping", "delimiter", "choices", "target", "mode",
        ]));
    }
}
