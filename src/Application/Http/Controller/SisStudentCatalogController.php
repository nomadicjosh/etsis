<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\ChangeStudentCatalogCommand;
use Domain\Student\Query\StudentCatalogChangeQuery;
use Domain\Student\Query\StudentCatalogChoicesQuery;
use Domain\Student\Query\StudentCatalogHistoryQuery;
use Domain\Student\Query\StudentCatalogQuery;
use Domain\Student\Query\StudentCatalogReceiptQuery;
use Domain\Student\Query\StudentCatalogReviewQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentCatalogController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function show(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StudentCatalogQuery(new EntityId($student), new EntityId($assignment))),
        );
    }

    public function receipt(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        $saved = $this->queries->execute(
            new StudentCatalogReceiptQuery(new EntityId($student), new EntityId($assignment), $operation),
        );
        return new JsonResponse(['receipt' => $saved], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function choices(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new StudentCatalogChoicesQuery(
                    new EntityId($student),
                    new EntityId($assignment),
                    FormInput::from($request)->optionalId("after"),
                ),
            ),
        );
    }

    public function review(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new StudentCatalogReviewQuery(
                    new EntityId($student),
                    new EntityId($assignment),
                    $f->id("catalog_id"),
                    $f->integer("version", -1),
                    $f->bodyText("note"),
                ),
            ),
        );
    }

    public function commit(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($assignment),
            $f->id("catalog_id"),
            $f->id("operation_id"),
            $f->integer("version", -1),
            $f->bodyText("note"),
            $f->bodyText("review_token"),
        ];
        $this->commands->execute(new ChangeStudentCatalogCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new StudentCatalogChangeQuery(...$arguments)));
    }

    public function history(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new StudentCatalogHistoryQuery(
                    new EntityId($student),
                    new EntityId($assignment),
                    FormInput::from($request)->optionalText("cursor", 4096),
                    FormInput::from($request)->optionalId("after"),
                ),
            ),
        );
    }
}
