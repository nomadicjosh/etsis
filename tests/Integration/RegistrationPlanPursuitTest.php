<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Gradebook\GradeDefinition;
use Domain\Registration\ValueObject\RegistrationPlanSelection;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class RegistrationPlanPursuitTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function fixture(): array
    {
        $f = new SisFixture();
        $owner = $f->user();
        $student = $f->student($owner)->id;
        $program = EntityId::generate();
        $f->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'SECOND', 'title' => 'Fictional second program',
        ]);
        $pursuit = $f->assignProgram($student, $program, $f->term);
        $plan = new RegistrationPlanSelection($student, $f->section(fee: 1000)->id, $f->section(fee: 2000)->id)
            ->withPursuit($pursuit);
        return [$f, $plan, $owner];
    }

    private function snapshot(SisFixture $f): array
    {
        return array_map($f->sql->rows(...), [
            'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_enrollments',
            'sis_academic_credits', 'sis_student_accounts', 'sis_registration_batches', 'sis_audit',
            'sis_student_programs', 'sis_work_pursuit_scopes',
        ]);
    }

    private function commit(SisFixture $f, RegistrationPlanSelection $plan, array $review): array
    {
        return $f->registrationBatches()->commitPlan(
            new EntityId($review['operation_id']),
            $plan,
            $review['revision'],
            $review['review_token'],
            true,
        );
    }

    public function testSelectedPursuitOwnsEveryAttemptAndPrimaryFeesRemainOncePerTerm(): void
    {
        [$f, $plan] = $this->fixture();
        $primary = $f->admissions->student($plan->student)->programId;
        $rules = new \Infrastructure\Persistence\Repository\EventSourcedBillingRuleRepository(
            $f->sql,
            \EventStoreFixture::framework($f->connection->queryBuilder()),
            $f->transactions,
            \EventStoreFixture::financialWriter($f->connection->queryBuilder()),
        );
        $other = new EntityId($f->sql->one('sis_student_programs', ['id' => $plan->pursuit()->value])['program_id']);
        foreach ([[$primary, 500], [$other, 9000]] as [$program, $minor]) {
            $rules->save(\Domain\Finance\BillingRule::define(
                new \Domain\Finance\ValueObject\BillingRuleId(),
                $f->term,
                $program,
                'Fictional program term fee',
                'fee',
                new \Domain\Finance\ValueObject\Money($minor, 'USD'),
                $f->access->actor,
            ), $f->financialCommands()->context($f->access->actor, EntityId::generate(), 'Fictional fee publication.'));
        }
        $review = $f->registrationBatches()->reviewPlan($plan, true);
        self::assertSame(3500, $review['totals']['USD']);
        self::assertSame([$plan->pursuit()->value, $plan->pursuit()->value], array_map(
            static fn(array $row): string => $row['student']['assignment_id'],
            $review['sections'],
        ));
        self::assertSame(2, $this->commit($f, $plan, $review)['created']);
        self::assertSame(3500, $f->sql->rows('sis_account_balances')[0]['balance_minor']);
        foreach ($f->sql->rows('sis_academic_credits') as $credit) {
            self::assertSame($plan->pursuit()->value, $f->workPursuitLedger()->load(
                new EntityId($credit['id']),
            )->projection()['owner_assignment_id']);
        }
        self::assertSame($primary->value, $f->admissions->student($plan->student)->programId->value);
        $receipt = $this->commit($f, $plan, $review);
        $f->programStatusLedger()->change(
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($f->sql)
                ->assignment($plan->pursuit()),
            'closed',
            EntityId::generate(),
            $f->access->actor,
            'Fictional later closure.',
        );
        $before = $this->snapshot($f);
        self::assertSame($receipt, $this->commit($f, $plan, $review));
        self::assertSame($before, $this->snapshot($f));
        try {
            $this->commit($f, $plan->withPursuit($f->workPursuits()->activePursuit($plan->student)), $review);
            self::fail('A changed pursuit reused an accepted schedule.');
        } catch (AccessDeniedException | ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testCompletionUsesAcceptedSecondaryPrerequisitesWithoutBorrowingPrimaryWork(): void
    {
        [$f, $plan] = $this->fixture();
        $f->legacyGrade(new GradeDefinition(EntityId::generate(), 'P', 0, true, false));
        $required = $f->section(faculty: $f->access->actor);
        $enrollment = $f->service->register($plan->student, $required->id, assignment: $plan->pursuit());
        $grade = new EntityId($f->gradeCatalog()->byCode('P', $plan->student)['id']);
        $review = $f->academicCredits()->review(
            $plan->student,
            $required->id,
            $enrollment->id,
            $grade,
            0,
            assignment: $plan->pursuit(),
            reason: 'Fictional secondary-pursuit completion.',
        );
        $f->academicCredits()->commit($plan->student, $required->id, $review['review_token']);
        $next = $f->registration->section($plan->sections[0]);
        $f->registration->addPrerequisite($next->courseId, $required->courseId);
        self::assertFalse($f->registrationBatches()->reviewPlan($plan->withPursuit(null), true)['can_confirm']);
        $review = $f->registrationBatches()->reviewPlan($plan, true);
        self::assertTrue($review['can_confirm']);
        self::assertSame(2, $this->commit($f, $plan, $review)['created']);
    }

    public function testForeignAndNewlyClosedPursuitsCannotAcceptASchedule(): void
    {
        [$f, $plan] = $this->fixture();
        $foreign = $f->workPursuits()->activePursuit($f->student($f->user())->id);
        $before = $this->snapshot($f);
        try {
            $f->registrationBatches()->reviewPlan($plan->withPursuit($foreign), true);
            self::fail('A foreign pursuit was reviewed.');
        } catch (ValidationException) {
            self::assertSame($before, $this->snapshot($f));
        }
        $review = $f->registrationBatches()->reviewPlan($plan, true);
        $f->programStatusLedger()->change(
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($f->sql)
                ->assignment($plan->pursuit()),
            'closed',
            EntityId::generate(),
            $f->access->actor,
            'Fictional closure before confirmation.',
        );
        $before = $this->snapshot($f);
        try {
            $this->commit($f, $plan, $review);
            self::fail('A closed pursuit accepted a schedule.');
        } catch (ValidationException | ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public static function finalChanges(): array
    {
        return [['closure'], ['attribution']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('finalChanges')]
    public function testFinalPursuitChangeRollsBackTheWholePlan(string $change): void
    {
        [$f, $plan] = $this->fixture();
        $review = $f->registrationBatches()->reviewPlan($plan, true);
        $before = $this->snapshot($f);
        $audit = new class ($f, $plan, $change) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(
                private SisFixture $fixture,
                private RegistrationPlanSelection $plan,
                private string $change,
            ) {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'registration.plan_completed') {
                    if ($this->change === 'attribution') {
                        $credit = new EntityId($this->fixture->sql->rows('sis_academic_credits')[0]['id']);
                        $service = $this->fixture->workPursuits();
                        $review = $service->review(
                            $this->plan->student,
                            $credit,
                            $service->activePursuit($this->plan->student),
                            'correct_attribution',
                            'Fictional intervening attribution correction.',
                        );
                        $service->commit($this->plan->student, $credit, $review['review_token']);
                        return;
                    }
                    $this->fixture->programStatusLedger()->change(
                        new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($this->fixture->sql)
                            ->assignment($this->plan->pursuit()),
                        'closed',
                        EntityId::generate(),
                        $actor,
                        'Fictional intervening closure.',
                    );
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        try {
            $f->registrationBatches($audit)->commitPlan(
                new EntityId($review['operation_id']),
                $plan,
                $review['revision'],
                $review['review_token'],
                true,
            );
            self::fail('A schedule completed after its selected pursuit or work ownership changed.');
        } catch (ValidationException | ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }
}
