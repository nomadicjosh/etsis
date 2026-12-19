<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Portal\Query\StudentDegreeProgressQuery;
use Domain\Portal\Query\StudentProgramsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PortalStudentProgressController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function programs(ServerRequest $request, string $student): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new StudentProgramsQuery(new EntityId($student), FormInput::from($request)->optionalId("after")),
        ));
    }

    public function review(string $student, string $assignment): ResponseInterface
    {
        $review = $this->queries->execute(
            new StudentDegreeProgressQuery(new EntityId($student), new EntityId($assignment)),
        );
        // Correlate the reply without including raw identifiers in the degree report.
        return new JsonResponse([
            'review_scope' => hash('sha256', "degree-progress:{$student}:{$assignment}"),
        ] + $review);
    }
}
