<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Advising\Command\AssignStudentAdvisorsCommand;
use Domain\Advising\Query\AdvisedDegreeAuditDocumentQuery;
use Domain\Advising\Query\AdvisedDegreeProgressQuery;
use Domain\Advising\Query\AdvisedDirectoryPrivacyQuery;
use Domain\Advising\Query\AdvisedStudentsQuery;
use Domain\Advising\Query\AdvisorAssignmentReviewQuery;
use Domain\Advising\Query\AdvisorCandidatesQuery;
use Domain\Advising\Query\AdvisorDecisionReceiptQuery;
use Domain\Advising\Query\AdvisorTimelineQuery;
use Domain\Advising\Query\AssignedStudentAdvisorsQuery;
use Domain\Advising\Query\OwnStudentAdvisorsQuery;
use Domain\Advising\Query\StudentAdvisorsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisAdvisingController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function view(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new StudentAdvisorsQuery(new EntityId($student), new EntityId($pursuit)),
        ));
    }
    public function decisionReceipt(string $student, string $pursuit, string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdvisorDecisionReceiptQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($reference),
        )));
    }

    public function review(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $this->requireRows($request);
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new AdvisorAssignmentReviewQuery(
                new EntityId($student),
                new EntityId($pursuit),
                $f->values("rows", 50),
                $f->text("revision", 64),
                $f->bodyText("reason"),
            )),
        );
    }
    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $this->requireRows($request);
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($pursuit),
            $f->id("operation_id"),
            $f->values("rows", 50),
            $f->text("revision", 64),
            $f->bodyText("reason"),
            $f->bodyText("review_token"),
        ];
        $this->commands->execute(new AssignStudentAdvisorsCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new AssignedStudentAdvisorsQuery(...$arguments)));
    }
    public function candidates(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new AdvisorCandidatesQuery($f->search("search", 80), $f->optionalId("after"))),
        );
    }
    public function timeline(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new AdvisorTimelineQuery(
                new EntityId($student),
                new EntityId($pursuit),
                FormInput::from($request)->optionalText("cursor", 8192),
            )),
        );
    }
    public function owner(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new OwnStudentAdvisorsQuery(new EntityId($student), new EntityId($pursuit)),
        ));
    }
    public function mine(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new AdvisedStudentsQuery($f->search("search", 80), $f->optionalId("after"))),
        );
    }
    public function progress(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new AdvisedDegreeProgressQuery(new EntityId($student), new EntityId($pursuit)),
        ));
    }
    public function progressDocument(string $student, string $pursuit): ResponseInterface
    {
        $bytes = $this->queries->execute(
            new AdvisedDegreeAuditDocumentQuery(new EntityId($student), new EntityId($pursuit)),
        );
        return new TextResponse($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="unofficial-degree-audit.pdf"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
    public function directoryPrivacy(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new AdvisedDirectoryPrivacyQuery(new EntityId($student), new EntityId($pursuit)),
        ));
    }
    private function requireRows(#[\SensitiveParameter] ServerRequest $request): void
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists("rows", $body)) {
            throw new \InvalidArgumentException(
                "Provide advisor assignments, including an explicit empty list to clear them.",
            );
        }
    }
}
