<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicRecord\Command\CommitAcademicCourseCommand;
use Domain\AcademicRecord\Command\CommitAcademicDatesCommand;
use Domain\AcademicRecord\Query\AcademicChronologyReviewQuery;
use Domain\AcademicRecord\Query\AcademicCourseChoicesQuery;
use Domain\AcademicRecord\Query\AcademicCourseReceiptQuery;
use Domain\AcademicRecord\Query\AcademicCourseReviewQuery;
use Domain\AcademicRecord\Query\AcademicCourseSearchQuery;
use Domain\AcademicRecord\Query\AcademicDateReceiptQuery;
use Domain\AcademicRecord\Query\AcademicDateReviewQuery;
use Domain\AcademicRecord\Query\AcademicDetailsReviewQuery;
use Domain\AcademicRecord\Query\CommittedAcademicCourseQuery;
use Domain\AcademicRecord\Query\CommittedAcademicDatesQuery;
use Domain\AcademicRecord\ValueObject\AcademicDateDecisionScope;
use Domain\AcademicRecord\ValueObject\AcademicDateKind;
use Domain\Gradebook\Command\AddAssignmentCommand;
use Domain\Gradebook\Command\AttributeArchivedMarkCommand;
use Domain\Gradebook\Command\CommitFinalGradeCommand;
use Domain\Gradebook\Command\EditAssignmentCommand;
use Domain\Gradebook\Command\RecordAttendanceCommand;
use Domain\Gradebook\Command\RecordScoreCommand;
use Domain\Gradebook\Command\SaveGradebookCalculationCommand;
use Domain\Gradebook\Query\AcceptedScoresQuery;
use Domain\Gradebook\Query\ArchivedMarkAttributionQuery;
use Domain\Gradebook\Query\ArchivedMarkAttributionReceiptQuery;
use Domain\Gradebook\Query\ArchivedMarkComparisonQuery;
use Domain\Gradebook\Query\AssignmentQuery;
use Domain\Gradebook\Query\AttendanceHistoryQuery;
use Domain\Gradebook\Query\AttendanceRosterQuery;
use Domain\Gradebook\Query\CommittedFinalGradeQuery;
use Domain\Gradebook\Query\FinalGradeReceiptQuery;
use Domain\Gradebook\Query\FinalGradeReviewQuery;
use Domain\Gradebook\Query\GradebookCalculationSetupQuery;
use Domain\Gradebook\Query\GradebookSummaryQuery;
use Domain\Gradebook\Query\GradeChoicesQuery;
use Domain\Gradebook\Query\GradeHistoryQuery;
use Domain\Gradebook\Query\RecordedAttendanceQuery;
use Domain\Gradebook\Query\RetainedMarksQuery;
use Domain\Gradebook\Query\ScoreOverviewQuery;
use Domain\Gradebook\Query\ScorePageQuery;
use Domain\Gradebook\Query\ScoreRosterQuery;
use Domain\Gradebook\ValueObject\CourseworkGradePolicy;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisGradebookController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function retainedMarks(
        ServerRequest $request,
        string $student,
        string $enrollment,
        string $kind,
    ): ResponseInterface {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RetainedMarksQuery(
            new EntityId($student),
            $form->id('section_id'),
            new EntityId($enrollment),
            $kind,
            $form->optionalId('after'),
            $form->has('mark_id') ? $form->id('mark_id') : null,
            $form->has('withdrawal_sequence') ? $form->integer('withdrawal_sequence', 1, 2147483646) : null,
        )));
    }

    public function compareMarks(
        ServerRequest $request,
        string $student,
        string $enrollment,
        string $kind,
    ): ResponseInterface {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ArchivedMarkComparisonQuery(
            new EntityId($student),
            $form->id('section_id'),
            new EntityId($enrollment),
            $kind,
            $form->id('mark_id'),
            $form->integer('version', 1),
            $form->has('current_enrollment_id') ? $form->id('current_enrollment_id') : null,
            $form->has('other_removed_enrollment_id') ? $form->id('other_removed_enrollment_id') : null,
            $form->has('withdrawal_sequence') ? $form->integer('withdrawal_sequence', 1, 2147483646) : null,
        )));
    }

    public function markAttributionReceipt(
        ServerRequest $request,
        string $student,
        string $enrollment,
        string $kind,
    ): ResponseInterface {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ArchivedMarkAttributionReceiptQuery(
            new EntityId($student),
            $form->id('section_id'),
            new EntityId($enrollment),
            $kind,
            $form->id('mark_id'),
            $form->id('operation_id'),
        )));
    }

    public function attributeMark(
        ServerRequest $request,
        string $student,
        string $enrollment,
        string $kind,
    ): ResponseInterface {
        $form = FormInput::from($request);
        $fields = [
            new EntityId($student),
            $form->id('section_id'),
            new EntityId($enrollment),
            $kind,
            $form->id('mark_id'),
            $form->integer('version', 1),
            $form->id('operation_id'),
            $form->text('source_hash', 64),
            $form->text('evidence_reference', 200),
            $form->text('reason', 1000),
            $form->requiredBoolean('verified'),
            $form->integer('attribution_version', 0, 1999),
            $form->optionalId('target_operation_id'),
        ];
        $this->commands->execute(new AttributeArchivedMarkCommand(...$fields));
        return new JsonResponse($this->queries->execute(new ArchivedMarkAttributionQuery(...$fields)));
    }

    public function calculationSetup(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradebookCalculationSetupQuery(new EntityId($id))));
    }

    public function saveCalculation(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        $weights = is_array($body) ? $body["weights"] ?? null : null;
        $policy = is_array($body) ? $body["grade_policy"] ?? null : null;
        if (!is_array($policy)) {
            throw new ValidationException([
                [
                    "field" => "grade_policy",
                    "message" => trans("Supply the reviewed final-grade comparison policy."),
                ],
            ]);
        }
        $categories = is_array($body) ? $body["categories"] ?? [] : [];
        if (!is_array($weights) || !is_array($categories)) {
            throw new ValidationException([
                [
                    "field" => !is_array($categories) ? "categories" : "weights",
                    "message" => trans("Supply valid assignment weights and category lists."),
                ],
            ]);
        }
        $section = new EntityId($id);
        $this->commands->execute(new SaveGradebookCalculationCommand(
            $section,
            $f->text("mode", 8),
            $weights,
            $f->text("revision", 64),
            $categories,
            new CourseworkGradePolicy($policy),
            $f->optionalText("grade_policy_scope", 16),
        ));
        return new JsonResponse($this->queries->execute(new GradebookCalculationSetupQuery($section)));
    }

    public function summary(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradebookSummaryQuery(
            new EntityId($student),
            new EntityId($id),
            FormInput::from($request)->id("enrollment_id"),
        )));
    }

    public function assignment(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $assignment = EntityId::generate();
        $this->commands->execute(new AddAssignmentCommand(
            $assignment,
            new EntityId($id),
            $f->text("title"),
            $f->integer("possible_hundredths", 0, 1000000),
            $f->date("due_on"),
            $this->bonus($f),
        ));

        return new JsonResponse(["id" => $assignment->value], 201);
    }

    public function showAssignment(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AssignmentQuery(new EntityId($id))));
    }

    public function editAssignment(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new EditAssignmentCommand(
            new EntityId($id),
            $f->text("title"),
            $f->integer("possible_hundredths", 0, 1000000),
            $f->date("due_on"),
            $f->text("revision", 64),
            $this->bonus($f),
        ));

        return new JsonResponse(["status" => "saved"]);
    }

    public function scorePage(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ScorePageQuery(
            new EntityId($student),
            new EntityId($id),
            $form->optionalId("after"),
            $form->id("enrollment_id"),
        )));
    }

    public function scoreRoster(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ScoreRosterQuery(
            new EntityId($id),
            $f->search(),
            $f->optionalText("state", 8) ?? "all",
            $f->optionalId("after"),
        )));
    }

    public function attendanceHistory(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AttendanceHistoryQuery(
            new EntityId($student),
            new EntityId($id),
            $form->optionalId("after"),
            $form->id("enrollment_id"),
        )));
    }

    public function score(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new RecordScoreCommand(
            new EntityId($id),
            $f->id("student_id"),
            $f->optionalInteger("earned_hundredths"),
            $f->integer("version"),
            $this->excusal($f),
            $f->text("assignment_revision", 64),
            $f->id("enrollment_id"),
        ));

        return new JsonResponse(["status" => "graded"]);
    }

    public function gradeChoices(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new GradeChoicesQuery(
            new EntityId($student),
            new EntityId($id),
            $input->optionalId("assignment_id"),
            $input->id("enrollment_id"),
        )));
    }

    public function reviewFinalGrade(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new FinalGradeReviewQuery(
            $f->id("student_id"),
            new EntityId($id),
            $f->id("grade_id"),
            $f->integer("version", 0),
            $f->optionalId("assignment_id"),
            $this->reason($request, $f),
            $f->optionalText("effective_on", 10),
            $f->boolean("grade_evidence"),
            $f->optionalText("coursework_revision", 64),
            $f->id("enrollment_id"),
            $f->boolean("initial_only"),
            $f->boolean("reconcile_withdrawal_quantities"),
            $f->optionalInteger("attempted_milli"),
        )));
    }

    public function commitFinalGrade(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $student = $f->id("student_id");
        $section = new EntityId($id);
        $token = $f->text("review_token", CommitFinalGradeCommand::TOKEN_LIMIT);
        $this->commands->execute(new CommitFinalGradeCommand($student, $section, $token));
        return new JsonResponse($this->queries->execute(new CommittedFinalGradeQuery($student, $section, $token)));
    }

    public function finalGradeReceipt(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new FinalGradeReceiptQuery(
            new EntityId($student),
            new EntityId($id),
            $form->id('enrollment_id'),
            $form->id('operation_id'),
        )));
    }

    public function acceptedScores(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AcceptedScoresQuery(
            new EntityId($student),
            new EntityId($id),
            $form->id('enrollment_id'),
            $form->id('credit_id'),
            $form->integer('decision', 1),
            $form->has('assignment_id') && !$form->has('page') ? null : $form->integer('page', 1, 20),
            $form->has('assignment_id') ? $form->id('assignment_id') : null,
        )));
    }

    public function gradeHistory(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new GradeHistoryQuery(
            new EntityId($student),
            new EntityId($id),
            $form->id("enrollment_id"),
            $form->optionalText("cursor", 16384),
        )));
    }

    public function reviewChronology(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        foreach (["academic_on", "completed_on"] as $field) {
            if (!is_array($body) || !array_key_exists($field, $body)) {
                throw new ValidationException([
                    ["field" => $field, "message" => trans("Enter this date, or explicitly mark it unknown.")],
                ]);
            }
        }
        return new JsonResponse($this->queries->execute(new AcademicChronologyReviewQuery(
            new EntityId($student),
            new EntityId($id),
            $f->id("enrollment_id"),
            $f->optionalText("academic_on", 10),
            $f->optionalText("completed_on", 10),
            $f->integer("version", 0),
            $f->bodyText("reason"),
        )));
    }

    public function commitChronology(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        return $this->commitDates($request, $id, $student, AcademicDateDecisionScope::Chronology);
    }

    public function academicDateReceipt(
        string $id,
        string $student,
        string $enrollment,
        string $reference,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new AcademicDateReceiptQuery(
            new EntityId($student),
            new EntityId($id),
            new EntityId($enrollment),
            new EntityId($reference),
        )));
    }

    public function reviewAcademicDetails(
        ServerRequest $request,
        string $id,
        string $student,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        foreach (["academic_on", "completed_on"] as $field) {
            if (!is_array($body) || !array_key_exists($field, $body)) {
                throw new ValidationException([
                    ["field" => $field, "message" => trans("Enter the source date or explicitly mark it unknown.")],
                ]);
            }
        }
        return new JsonResponse($this->queries->execute(new AcademicDetailsReviewQuery(
            new EntityId($student),
            new EntityId($id),
            $f->id("enrollment_id"),
            $f->optionalText("academic_on", 10),
            $f->optionalText("completed_on", 10),
            $f->id("posting_term_id"),
            $f->integer("version"),
            $f->bodyText("reason"),
            $f->text("effective_on", 10),
        )));
    }

    public function commitAcademicDetails(
        ServerRequest $request,
        string $id,
        string $student,
    ): ResponseInterface {
        return $this->commitDates($request, $id, $student, AcademicDateDecisionScope::Details);
    }

    public function reviewCompletion(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        return $this->reviewDate($request, $id, $student, AcademicDateKind::Completion);
    }

    public function reviewAcademicPeriod(
        ServerRequest $request,
        string $id,
        string $student,
    ): ResponseInterface {
        return $this->reviewDate($request, $id, $student, AcademicDateKind::Period);
    }

    private function reviewDate(
        ServerRequest $request,
        string $id,
        string $student,
        AcademicDateKind $kind,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists($kind->value, $body)) {
            throw new ValidationException([
                [
                    "field" => $kind->value,
                    "message" => sprintf(trans("Enter the %s, or explicitly clear it."), $kind->label()),
                ],
            ]);
        }
        return new JsonResponse($this->queries->execute(new AcademicDateReviewQuery(
            new EntityId($student),
            new EntityId($id),
            $f->id("enrollment_id"),
            $f->optionalText($kind->value, 10),
            $f->integer("version", 0),
            $f->bodyText("reason"),
            $kind,
        )));
    }

    public function commitCompletion(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        return $this->commitDates($request, $id, $student, AcademicDateDecisionScope::Completion);
    }

    public function commitAcademicPeriod(
        ServerRequest $request,
        string $id,
        string $student,
    ): ResponseInterface {
        return $this->commitDates($request, $id, $student, AcademicDateDecisionScope::Period);
    }

    public function academicCourseSearch(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AcademicCourseSearchQuery(
            new EntityId($student),
            new EntityId($id),
            $f->id("enrollment_id"),
            $f->search(),
            $f->optionalId("after"),
        )));
    }

    public function coursePublications(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AcademicCourseChoicesQuery(
            new EntityId($student),
            new EntityId($id),
            $f->id("enrollment_id"),
            $f->optionalText("cursor", 4096),
            $f->optionalId("course_id"),
        )));
    }

    public function reviewCoursePublication(
        ServerRequest $request,
        string $id,
        string $student,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AcademicCourseReviewQuery(
            new EntityId($student),
            new EntityId($id),
            $f->id("enrollment_id"),
            $f->id("course_version_id"),
            $f->integer("version", 0),
            $f->text("effective_on", 10),
            $f->bodyText("reason"),
            $f->optionalId("course_id"),
        )));
    }

    public function coursePublicationReceipt(
        string $id,
        string $student,
        string $enrollment,
        string $reference,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new AcademicCourseReceiptQuery(
            new EntityId($student),
            new EntityId($id),
            new EntityId($enrollment),
            new EntityId($reference),
        )));
    }

    public function commitCoursePublication(
        ServerRequest $request,
        string $id,
        string $student,
    ): ResponseInterface {
        $studentId = new EntityId($student);
        $section = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 16384);
        $this->commands->execute(new CommitAcademicCourseCommand($studentId, $section, $token));
        return new JsonResponse($this->queries->execute(
            new CommittedAcademicCourseQuery($studentId, $section, $token),
        ));
    }

    public function attendanceRoster(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AttendanceRosterQuery(
            new EntityId($id),
            $f->optionalText("held_on", 10) === null ? null : $f->date("held_on"),
            $f->search(),
            $f->optionalText("state", 12) ?? "all",
            $f->optionalId("after"),
        )));
    }

    public function attendance(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $student = $f->id("student_id");
        $section = new EntityId($id);
        $heldOn = $f->date("held_on");
        $status = $f->text("status", 12);
        $revision = $f->optionalText("revision", 64);
        $enrollment = $f->id("enrollment_id");
        $this->commands->execute(new RecordAttendanceCommand(
            $student,
            $section,
            $heldOn,
            $status,
            $revision,
            $enrollment,
        ));
        return new JsonResponse($this->queries->execute(
            new RecordedAttendanceQuery($student, $section, $heldOn, $status, $enrollment),
        ));
    }

    public function scores(ServerRequest $request, string $id, string $student): ResponseInterface
    {
        $overview = $this->queries->execute(new ScoreOverviewQuery(
            new EntityId($student),
            new EntityId($id),
            FormInput::from($request)->id("enrollment_id"),
        ));
        return new JsonResponse(["scores" => $overview["items"]]);
    }

    private function commitDates(
        ServerRequest $request,
        string $id,
        string $student,
        AcademicDateDecisionScope $scope,
    ): ResponseInterface {
        $studentId = new EntityId($student);
        $section = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 16384);
        $this->commands->execute(new CommitAcademicDatesCommand($studentId, $section, $token, $scope));
        return new JsonResponse($this->queries->execute(
            new CommittedAcademicDatesQuery($studentId, $section, $token, $scope),
        ));
    }

    private function reason(ServerRequest $request, FormInput $f): string
    {
        $body = $request->getParsedBody();
        return !is_array($body) || !array_key_exists("reason", $body) || $body["reason"] === ""
        ? ""
        : $f->bodyText("reason");
    }

    private function bonus(FormInput $input): int
    {
        try {
            return $input->optionalInteger("bonus_hundredths") ?? 0;
        } catch (\InvalidArgumentException) {
            throw new ValidationException([
                [
                    "field" => "bonus_hundredths",
                    "message" => trans("Enter a non-negative bonus limit in hundredths of a point."),
                ],
            ]);
        }
    }

    private function excusal(FormInput $input): ?bool
    {
        try {
            return $input->optionalBoolean("excused");
        } catch (\InvalidArgumentException) {
            throw new ValidationException([
                [
                    "field" => "excused",
                    "message" => trans("Choose whether this assignment is excused."),
                ],
            ]);
        }
    }
}
