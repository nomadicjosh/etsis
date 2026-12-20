<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\View\ActorNames;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Command\AcceptTransferCourseCommand;
use Domain\Transfer\Command\ConfirmTransferAwardChangeCommand;
use Domain\Transfer\Command\RecordTransferAcademicDetailsCommand;
use Domain\Transfer\Query\TransferAcademicDetailsHistoryQuery;
use Domain\Transfer\Query\TransferAcademicDetailsReceiptQuery;
use Domain\Transfer\Query\TransferAcademicDetailsReviewQuery;
use Domain\Transfer\Query\TransferAwardChangePreviewQuery;
use Domain\Transfer\Query\TransferAwardHistoryQuery;
use Domain\Transfer\Query\TransferAwardQuery;
use Domain\Transfer\Query\TransferCorrectionQuery;
use Domain\Transfer\Query\TransferCorrectionReceiptQuery;
use Domain\Transfer\Query\TransferCourseChoicesQuery;
use Domain\Transfer\Query\TransferCourseHistoryQuery;
use Domain\Transfer\Query\TransferCourseReceiptQuery;
use Domain\Transfer\Query\TransferCourseReviewQuery;
use Domain\Transfer\Query\TransferCourseSearchQuery;
use Domain\Transfer\ValueObject\AwardChange;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisTransferAwardController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private ActorNames $names,
    ) {
    }

    public function show(string $student, string $award): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new TransferAwardQuery(new EntityId($student), new EntityId($award)),
        ));
    }

    public function preview(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferAwardChangePreviewQuery(
            new EntityId($student),
            new EntityId($award),
            $this->change($request),
        )));
    }

    public function confirm(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);
        $studentId = new EntityId($student);
        $awardId = new EntityId($award);
        $operation = $f->id("operation_id");
        $this->commands->execute(new ConfirmTransferAwardChangeCommand(
            $studentId,
            $awardId,
            $operation,
            $this->change($request),
            $f->text("revision", 64),
            $f->optionalText("review_token", 8192),
        ));

        return new JsonResponse($this->queries->execute(
            new TransferCorrectionReceiptQuery($studentId, $awardId, $operation),
        ));
    }

    public function history(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $history = $this->queries->execute(new TransferAwardHistoryQuery(
            new EntityId($student),
            new EntityId($award),
            FormInput::from($request)->optionalId("after"),
        ));
        if (is_array($history["items"] ?? null)) {
            $history["items"] = $this->names->attach($history["items"]);
        }

        return new JsonResponse($history);
    }

    public function correction(string $student, string $award, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferCorrectionQuery(
            new EntityId($student),
            new EntityId($award),
            new EntityId($operation),
        )));
    }

    public function receipt(string $student, string $award, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferCorrectionReceiptQuery(
            new EntityId($student),
            new EntityId($award),
            new EntityId($operation),
        )));
    }

    public function reviewPeriod(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists("academic_on", $body)) {
            throw new ValidationException([
                [
                    "field" => "academic_on",
                    "message" => trans("Enter the source period start or explicitly clear a known date."),
                ],
            ]);
        }

        return new JsonResponse($this->queries->execute(new TransferAcademicDetailsReviewQuery(
            new EntityId($student),
            new EntityId($award),
            $f->optionalText("academic_on", 10),
            $f->integer("version", 0),
            $f->bodyText("reason"),
            $f->text("completed_on", 10),
            $f->optionalText("effective_on", 10),
            $f->id("term_id"),
        )));
    }

    public function commitPeriod(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $studentId = new EntityId($student);
        $awardId = new EntityId($award);
        $token = FormInput::from($request)->text("review_token", 16384);
        $this->commands->execute(new RecordTransferAcademicDetailsCommand($studentId, $awardId, $token));

        return new JsonResponse($this->queries->execute(
            new TransferAcademicDetailsReceiptQuery($studentId, $awardId, $token),
        ));
    }

    public function periodHistory(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferAcademicDetailsHistoryQuery(
            new EntityId($student),
            new EntityId($award),
            FormInput::from($request)->optionalText("cursor", 16384),
        )));
    }

    public function courseSearch(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);

        return new JsonResponse($this->queries->execute(new TransferCourseSearchQuery(
            new EntityId($student),
            new EntityId($award),
            $f->optionalText("search", 80) ?? "",
            $f->optionalId("after"),
        )));
    }

    public function courseChoices(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);

        return new JsonResponse($this->queries->execute(new TransferCourseChoicesQuery(
            new EntityId($student),
            new EntityId($award),
            $f->optionalText("cursor", 16384),
            $f->optionalId("course_id"),
        )));
    }

    public function reviewCourse(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);

        return new JsonResponse($this->queries->execute(new TransferCourseReviewQuery(
            new EntityId($student),
            new EntityId($award),
            $f->id("course_version_id"),
            $f->integer("version", 0),
            $f->text("effective_on", 10),
            $f->bodyText("reason"),
            $f->optionalId("course_id"),
        )));
    }

    public function commitCourse(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $studentId = new EntityId($student);
        $awardId = new EntityId($award);
        $token = FormInput::from($request)->text("review_token", 16384);
        $this->commands->execute(new AcceptTransferCourseCommand($studentId, $awardId, $token));

        return new JsonResponse($this->queries->execute(
            new TransferCourseReceiptQuery($studentId, $awardId, $token),
        ));
    }

    public function courseHistory(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferCourseHistoryQuery(
            new EntityId($student),
            new EntityId($award),
            FormInput::from($request)->optionalText("cursor", 16384),
        )));
    }

    private function change(ServerRequest $request): AwardChange
    {
        $f = FormInput::from($request);

        return new AwardChange(
            $f->text("action", 12),
            $f->optionalInteger("credits_milli"),
            $f->optionalText("awarded_grade", 12),
            $f->text("reason", 10000),
            $f->optionalText("effective_on", 10),
        );
    }
}
