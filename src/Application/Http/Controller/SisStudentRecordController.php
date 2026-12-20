<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Query\StudentRecordProgramsQuery;
use Domain\Student\Query\StudentRecordQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentRecordController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StudentRecordQuery(new EntityId($id))));
    }

    public function programs(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new StudentRecordProgramsQuery(new EntityId($id), FormInput::from($request)->optionalId("after")),
        ));
    }
}
