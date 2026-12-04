<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class PortalPursuitRegistrationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
    }

    private function fixture(): array
    {
        $f = new CampusFixture();
        $s = $f->sis;
        $owner = $s->user();
        $student = $s->student($owner);
        $program = EntityId::generate();
        $s->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'SECOND', 'title' => 'Fictional second program',
        ]);
        $pursuit = $s->assignProgram($student->id, $program, $s->term);
        $section = $s->section(fee: 10000);
        $s->access->actor = $owner;
        $s->access->staff = false;
        return [$f, $student, $pursuit, $section];
    }

    private function commit(CampusFixture $f, array $review, EntityId $pursuit): array
    {
        return $f->service->register(
            new EntityId($review['students'][0]['id']),
            new EntityId($review['section']['id']),
            new EntityId($review['operation_id']),
            $review['revision'],
            $review['review_token'],
            assignment: $pursuit,
        );
    }

    public function testSecondaryPursuitKeepsItsAttributionAndPrimaryBillingWithoutDuplicateCharges(): void
    {
        [$f, $student, $pursuit, $section] = $this->fixture();
        $s = $f->sis;
        $primary = $s->admissions->student($student->id)->programId;
        $s->access->staff = true;
        $rules = new \Infrastructure\Persistence\Repository\EventSourcedBillingRuleRepository(
            $s->sql,
            \EventStoreFixture::framework($s->connection->queryBuilder()),
            $s->transactions,
            \EventStoreFixture::financialWriter($s->connection->queryBuilder()),
        );
        $secondary = new EntityId($s->sql->one('sis_student_programs', ['id' => $pursuit->value])['program_id']);
        foreach ([[$primary, 500], [$secondary, 9000]] as [$program, $minor]) {
            $rules->save(\Domain\Finance\BillingRule::define(
                new \Domain\Finance\ValueObject\BillingRuleId(),
                $s->term,
                $program,
                'Fictional program term fee',
                'fee',
                new \Domain\Finance\ValueObject\Money($minor, 'USD'),
                $s->access->actor,
            ), $s->financialCommands()->context($s->access->actor, EntityId::generate(), 'Fictional fee publication.'));
        }
        $s->access->staff = false;
        $review = $f->service->reviewRegistration($student->id, $section->id, assignment: $pursuit);
        self::assertSame($pursuit->value, $review['students'][0]['assignment_id']);
        self::assertSame(10500, $review['students'][0]['charges']['total_minor']);
        $receipt = $this->commit($f, $review, $pursuit);
        $enrollment = $s->registration->enrollment($student->id, $section->id);
        $credit = new EntityId($s->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value])['id']);
        self::assertSame($pursuit->value, $s->workPursuitLedger()->load($credit)->projection()['owner_assignment_id']);
        self::assertSame($primary->value, $s->admissions->student($student->id)->programId->value);
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($receipt, $this->commit($f, $review, $pursuit));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertCount(1, $s->sql->rows('sis_enrollments'));
    }

    public function testChangedPursuitCannotReuseTheReviewedOperationAndClosedChoicesCannotRegister(): void
    {
        [$f, $student, $pursuit, $section] = $this->fixture();
        $s = $f->sis;
        $primary = $s->workPursuits()->activePursuit($student->id);
        $review = $f->service->reviewRegistration($student->id, $section->id, assignment: $pursuit);
        $events = $s->sql->rows('sis_history_events');
        try {
            $this->commit($f, $review, $primary);
            self::fail('A changed pursuit reused a reviewed operation.');
        } catch (AccessDeniedException | ConcurrentModificationException) {
            self::assertSame($events, $s->sql->rows('sis_history_events'));
            self::assertSame([], $s->sql->rows('sis_enrollments'));
        }
        $s->programStatusLedger()->change(
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql)->assignment($pursuit),
            'closed',
            EntityId::generate(),
            $s->access->actor,
            'Fictional pursuit closure after review.',
        );
        $events = $s->sql->rows('sis_history_events');
        try {
            $this->commit($f, $review, $pursuit);
            self::fail('A closed pursuit registered.');
        } catch (ValidationException | ConcurrentModificationException) {
            self::assertSame($events, $s->sql->rows('sis_history_events'));
            self::assertSame([], $s->sql->rows('sis_enrollments'));
        }
    }

    public function testAnotherStudentsPursuitCannotBeUsedAndExistingWorkCannotBeReattributedByRegistration(): void
    {
        [$f, $student, $pursuit, $section] = $this->fixture();
        $s = $f->sis;
        $s->access->staff = true;
        $other = $s->student($s->user());
        $foreign = $s->workPursuits()->activePursuit($other->id);
        $s->access->staff = false;
        $events = $s->sql->rows('sis_history_events');
        try {
            $f->service->reviewRegistration($student->id, $section->id, assignment: $foreign);
            self::fail('A foreign pursuit was accepted.');
        } catch (ValidationException) {
            self::assertSame($events, $s->sql->rows('sis_history_events'));
        }
        $review = $f->service->reviewRegistration($student->id, $section->id, assignment: $pursuit);
        $this->commit($f, $review, $pursuit);
        $events = $s->sql->rows('sis_history_events');
        try {
            $f->service->reviewRegistration($student->id, $section->id, assignment: $pursuit);
            self::fail('An existing enrollment was reused as a new attribution decision.');
        } catch (ValidationException) {
            self::assertSame($events, $s->sql->rows('sis_history_events'));
            self::assertCount(1, $s->sql->rows('sis_enrollments'));
        }
    }

    public function testExactPublicCourseAndSectionFiltersDoNotFallBackToSimilarCodesOrInactiveSections(): void
    {
        [$f, $student, $pursuit, $section] = $this->fixture();
        $other = $f->sis->section();
        $first = $f->service->catalog(null, courseId: $section->courseId);
        self::assertSame([$section->id->value], array_column($first['items'], 'id'));
        self::assertSame([$other->id->value], array_column(
            $f->service->catalog(null, sectionId: $other->id)['items'],
            'id',
        ));
        self::assertSame([], $f->service->catalog(null, courseId: $section->courseId, sectionId: $other->id)['items']);
        $f->sis->sql->update('sis_sections', ['active' => 0], ['id' => $section->id->value]);
        self::assertSame([], $f->service->catalog(null, courseId: $section->courseId)['items']);
        self::assertSame([], $f->service->catalog(null, courseId: EntityId::generate())['items']);
    }
}
