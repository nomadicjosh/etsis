<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\Http\RegistrationPlanInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Command\AddCourseCommand;
use Domain\Registration\Command\ConfirmRegistrationCommand;
use Domain\Registration\Command\DropCourseCommand;
use Domain\Registration\Command\OfferSectionCommand;
use Domain\Registration\Command\RemoveRequiredCourseCommand;
use Domain\Registration\Command\RequireCourseCommand;
use Domain\Registration\Enum\DeliveryMode;
use Domain\Registration\Enum\EnrollmentBasis;
use Domain\Registration\Query\ClosureChargeQuery;
use Domain\Registration\Query\CourseDropReceiptQuery;
use Domain\Registration\Query\CourseDropReviewQuery;
use Domain\Registration\Query\RegistrationDenialsQuery;
use Domain\Registration\Query\RegistrationReviewQuery;
use Domain\Registration\Query\RemovedChargeComparisonQuery;
use Domain\Registration\Query\RemovedCourseChargeQuery;
use Domain\Registration\Query\ScheduleReviewQuery;
use Domain\Registration\Query\SingleRegistrationReceiptQuery;
use Domain\Registration\Query\WithdrawalCourseChargeQuery;
use Domain\Registration\ValueObject\RegistrationBatchSelection;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRegistrationController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function course(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new AddCourseCommand(
            $id,
            $f->text("code", 80),
            $f->text("title"),
            $f->integer("credits_milli", 0, 999999),
        ));
        return new JsonResponse(["id" => $id->value], 201);
    }

    public function section(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new OfferSectionCommand(
            $id,
            $f->id("course_id"),
            $f->id("term_id"),
            $f->optionalId("faculty_user_id"),
            $f->text("code", 80),
            $f->integer("capacity", 1, 100000),
            $f->boolean("web_registration"),
            new Money($f->integer("fee_minor"), $f->text("currency", 3)),
            DeliveryMode::parse($f->optionalText("delivery_mode", 24) ?? "unspecified"),
            minimumEnrollment: $f->optionalInteger('minimum_enrollment') ?? 0,
        ));
        return new JsonResponse(["id" => $id->value], 201);
    }

    public function prerequisite(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new RequireCourseCommand(
            new EntityId($id),
            FormInput::from($request)->id("required_course_id"),
        ));
        return new JsonResponse(["status" => "added"], 201);
    }

    public function removePrerequisite(string $id, string $required): ResponseInterface
    {
        $this->commands->execute(new RemoveRequiredCourseCommand(new EntityId($id), new EntityId($required)));
        return new JsonResponse(["status" => "removed"]);
    }

    public function register(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $selection = $this->selection($request);
        $byStaff = $f->boolean("by_staff");
        $this->commands->execute(new ConfirmRegistrationCommand(
            $operation,
            $selection,
            $f->text("revision", 64),
            $f->text("review_token", 8192),
            $byStaff,
        ));
        $result = $this->queries->execute(
            new SingleRegistrationReceiptQuery($selection->students[0], $operation, $byStaff),
        );
        return new JsonResponse(
            $result + [
                "id" => $result["registrations"][0]["enrollment_id"],
                "status" => $result["registrations"][0]["status"],
            ],
            201,
        );
    }

    public function staffDenials(string $student, string $section): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new RegistrationDenialsQuery(new EntityId($student), new EntityId($section), true),
        ));
    }

    public function ownerDenials(string $student, string $section): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new RegistrationDenialsQuery(new EntityId($student), new EntityId($section), false),
        ));
    }

    public function reviewRegistration(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RegistrationReviewQuery(
            $this->selection($request),
            FormInput::from($request)->boolean("by_staff"),
        )));
    }

    public function reviewSchedule(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(
            new ScheduleReviewQuery($f->id("student_id"), $f->id("section_id")),
        ));
    }

    public function reviewDrop(ServerRequest $request, string $student, string $section): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseDropReviewQuery(
            new EntityId($student),
            new EntityId($section),
            FormInput::from($request)->id("enrollment_id"),
        )));
    }

    public function dropReceipt(string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseDropReceiptQuery(new EntityId($operation))));
    }

    public function ownerClosureCharge(string $student, string $enrollment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new ClosureChargeQuery(new EntityId($student), new EntityId($enrollment)),
        ));
    }

    public function studentDropReceipt(string $student, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new CourseDropReceiptQuery(new EntityId($operation), new EntityId($student)),
        ));
    }

    public function removedCourseCharge(string $student, string $enrollment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new RemovedCourseChargeQuery(new EntityId($student), new EntityId($enrollment)),
        ));
    }

    public function compareRemovedCharges(
        ServerRequest $request,
        string $student,
        string $enrollment,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new RemovedChargeComparisonQuery(
            new EntityId($student),
            new EntityId($enrollment),
            FormInput::from($request)->id('later_enrollment_id'),
        )));
    }

    public function withdrawalCourseCharge(string $student, string $enrollment, string $sequence): ResponseInterface
    {
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $sequence) || (float) $sequence > 2147483646) {
            throw new RecordNotFoundException();
        }
        return new JsonResponse($this->queries->execute(new WithdrawalCourseChargeQuery(
            new EntityId($student),
            new EntityId($enrollment),
            (int) $sequence,
        )));
    }

    public function drop(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $this->commands->execute(new DropCourseCommand(
            $f->id("student_id"),
            $f->id("section_id"),
            $f->id("enrollment_id"),
            $f->integer("version"),
            $operation,
            $f->text("revision", 64),
            $f->text("effective_on", 10),
        ));
        return new JsonResponse($this->queries->execute(new CourseDropReceiptQuery($operation)));
    }

    private function selection(ServerRequest $request): RegistrationBatchSelection
    {
        $f = FormInput::from($request);
        return new RegistrationBatchSelection($f->id("section_id"), $f->id("student_id"))
            ->withCreditChoices(RegistrationPlanInput::credits($request))
            ->withBasis(EnrollmentBasis::parse($f->optionalText("basis", 16) ?? "standard"));
    }
}
