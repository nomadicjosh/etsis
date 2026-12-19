<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Query\StudentEnrollmentHistoryQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisEnrollmentHistoryController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function student(ServerRequest $request, string $student): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new StudentEnrollmentHistoryQuery(
                new EntityId($student),
                $input->optionalId("after"),
                $input->optionalId("enrollment_id"),
            )),
        );
    }
}
