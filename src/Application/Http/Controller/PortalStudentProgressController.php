<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Portal\Query\StudentDegreeAuditDocumentQuery;
use Domain\Portal\Query\StudentDegreeProgressQuery;
use Domain\Portal\Query\StudentProgramsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\TextResponse;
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

    public function document(string $student, string $assignment): ResponseInterface
    {
        $bytes = $this->queries->execute(
            new StudentDegreeAuditDocumentQuery(new EntityId($student), new EntityId($assignment)),
        );
        return new TextResponse($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="unofficial-degree-audit.pdf"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
