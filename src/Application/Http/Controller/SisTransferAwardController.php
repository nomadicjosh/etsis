<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferAwardService;
use Domain\Transfer\ValueObject\AwardChange;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTransferAwardController
{
    public function __construct(
        private TransferAwardService $service,
        private \Domain\Transfer\Service\TransferAcademicDetailsService $academicDetails,
        private \Domain\Transfer\Service\TransferCourseService $courses,
        private \Application\View\ActorNames $names,
    ) {
    }
    public function show(string $student, string $award): ResponseInterface
    {
        return new JsonResponse($this->service->view(new EntityId($student), new EntityId($award)));
    }
    public function preview(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse(
            $this->service->preview(new EntityId($student), new EntityId($award), $this->change($request)),
        );
    }
    public function confirm(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->confirm(
                new EntityId($student),
                new EntityId($award),
                $f->id("operation_id"),
                $this->change($request),
                $f->text("revision", 64),
                $f->optionalText("review_token", 8192),
            ),
        );
    }
    public function history(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $history = $this->service->history(
            new EntityId($student),
            new EntityId($award),
            FormInput::from($request)->optionalId("after"),
        );
        if (is_array($history["items"] ?? null)) {
            $history["items"] = $this->names->attach($history["items"]);
        }
        return new JsonResponse($history);
    }
    public function correction(string $student, string $award, string $operation): ResponseInterface
    {
        return new JsonResponse(
            $this->service->correction(new EntityId($student), new EntityId($award), new EntityId($operation)),
        );
    }
    public function receipt(string $student, string $award, string $operation): ResponseInterface
    {
        return new JsonResponse(
            $this->service->receipt(new EntityId($student), new EntityId($award), new EntityId($operation)),
        );
    }
    public function reviewPeriod(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists("academic_on", $body)) {
            throw new \Domain\Shared\Exception\ValidationException([
                [
                    "field" => "academic_on",
                    "message" => "Enter the source period start or explicitly clear a known date.",
                ],
            ]);
        }
        return new JsonResponse(
            $this->academicDetails->review(
                new EntityId($student),
                new EntityId($award),
                $f->optionalText("academic_on", 10),
                $f->integer("version", 0),
                $f->bodyText("reason"),
                $f->text("completed_on", 10),
                $f->optionalText("effective_on", 10),
                $f->id("term_id"),
            ),
        );
    }
    public function commitPeriod(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse(
            $this->academicDetails->commit(
                new EntityId($student),
                new EntityId($award),
                FormInput::from($request)->text("review_token", 16384),
            ),
        );
    }
    public function periodHistory(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse(
            $this->academicDetails->history(
                new EntityId($student),
                new EntityId($award),
                FormInput::from($request)->optionalText("cursor", 16384),
            ),
        );
    }
    public function courseSearch(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->courses->search(
            new EntityId($student),
            new EntityId($award),
            $f->optionalText("search", 80) ?? "",
            $f->optionalId("after"),
        ));
    }
    public function courseChoices(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse(
            $this->courses->choices(
                new EntityId($student),
                new EntityId($award),
                FormInput::from($request)->optionalText("cursor", 16384),
                FormInput::from($request)->optionalId("course_id"),
            ),
        );
    }
    public function reviewCourse(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->courses->review(
                new EntityId($student),
                new EntityId($award),
                $f->id("course_version_id"),
                $f->integer("version", 0),
                $f->text("effective_on", 10),
                $f->bodyText("reason"),
                $f->optionalId("course_id"),
            ),
        );
    }
    public function commitCourse(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse(
            $this->courses->commit(
                new EntityId($student),
                new EntityId($award),
                FormInput::from($request)->text("review_token", 16384),
            ),
        );
    }
    public function courseHistory(ServerRequest $request, string $student, string $award): ResponseInterface
    {
        return new JsonResponse(
            $this->courses->history(
                new EntityId($student),
                new EntityId($award),
                FormInput::from($request)->optionalText("cursor", 16384),
            ),
        );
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
