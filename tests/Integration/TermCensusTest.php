<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\TermCensusRepository;
use Domain\Student\Service\EnrollmentLoadPolicyService;
use Domain\Student\Service\TermCensusService;
use Infrastructure\Persistence\Repository\SqlTermCensusRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class TermCensusTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function census(SisFixture $s, ?TermCensusRepository $records = null): TermCensusService
    {
        return new TermCensusService(
            $records ?? new SqlTermCensusRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlEnrollmentLoadRepository($s->sql),
            $s->loadPolicies(),
            $s->registration,
            $s->enrollmentLedger(),
            $s->academicCredits(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
    }

    private function bands(EnrollmentLoadPolicyService $service, int $full): void
    {
        $r = $service->review(null, ['bands' => [
            ['code' => 'PART', 'label' => 'Part time', 'min_credits_milli' => 0],
            ['code' => 'FULL', 'label' => 'Full time', 'min_credits_milli' => $full],
        ]], $service->view(null)['revision'], 'Fictional institutional credit policy.');
        $service->publish(
            null,
            new EntityId($r['operation_id']),
            $r['definition'],
            $r['revision'],
            $r['reason'],
            $r['review_token']
        );
    }

    private function at(SisFixture $s, string $time): void
    {
        $s->clock->time = new \DateTimeImmutable($time);
    }

    /** @return array<string,array<string,mixed>> */
    private function rows(SisFixture $s): array
    {
        $rows = [];
        foreach ($s->sql->rows('sis_term_census_enrollments') as $row) {
            $rows[$row['student_id']] = $row;
        }
        return $rows;
    }

    public function testCensusDateIsValidatedVersionedAuditedAndNeedsTermDuty(): void
    {
        $s = new SisFixture();
        $census = $this->census($s);
        $saved = $census->saveDate($s->term, '2026-08-20', 0);
        self::assertSame(['term_id' => $s->term->value, 'census_on' => '2026-08-20', 'version' => 1], $saved);
        self::assertSame($saved, $census->saveDate($s->term, '2026-08-20', 0));
        self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'calendar.census_date_set']));
        foreach (['2026-07-31', '2026-12-21', '2026-02-30'] as $outside) {
            try {
                $census->saveDate($s->term, $outside, 1);
                self::fail('A census date outside the term was accepted.');
            } catch (ValidationException $error) {
                self::assertSame('census_on', $error->errors[0]['field']);
            }
        }
        try {
            $census->saveDate($s->term, '2026-08-21', 0);
            self::fail('A stale census date change was accepted.');
        } catch (ConcurrentModificationException) {
        }
        $cleared = $census->saveDate($s->term, null, 1);
        self::assertSame(2, $cleared['version']);
        self::assertNull($census->view($s->term)['census_on']);
        self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'calendar.census_date_cleared']));
        $s->access->staff = false;
        $s->access->grants = ['sis:student:read'];
        self::assertFalse($census->view($s->term)['can_edit']);
        $this->expectException(AccessDeniedException::class);
        $census->saveDate($s->term, '2026-08-20', 2);
    }

    public function testALateRunRecordsTheCensusMomentAndNeverChangesAfterwards(): void
    {
        $s = new SisFixture();
        $census = $this->census($s);
        $this->bands($s->loadPolicies(), 3000);
        $kept = $s->student();
        $dropped = $s->student();
        $late = $s->student();
        $first = $s->section();
        $second = $s->section();
        $s->service->register($kept->id, $first->id);
        $s->service->register($dropped->id, $first->id);
        $s->service->register($dropped->id, $second->id);
        $census->saveDate($s->term, '2026-08-20', 0);
        $this->at($s, '2026-08-20T23:00:00-07:00');
        self::assertSame(['terms' => 0, 'examined' => 0, 'published' => 0], $census->run(100));
        self::assertNull($census->view($s->term)['snapshot']);
        // After the census day: one student drops a course and another registers for the first time.
        $this->at($s, '2026-08-25T09:00:00-07:00');
        $s->drops->drop($dropped->id, $second->id);
        $s->service->register($late->id, $second->id);
        $this->bands($s->loadPolicies(), 9000);
        $events = $s->sql->rows('sis_history_events');
        $result = $census->run(100);
        self::assertSame(['terms' => 1, 'examined' => 3, 'published' => 1], $result);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $rows = $this->rows($s);
        self::assertSame([$kept->id->value, $dropped->id->value], array_values(array_intersect(
            [$kept->id->value, $dropped->id->value, $late->id->value],
            array_keys($rows),
        )));
        self::assertSame('counted', $rows[$dropped->id->value]['status']);
        $one = (int) $rows[$kept->id->value]['credits_milli'];
        self::assertSame(2 * $one, (int) $rows[$dropped->id->value]['credits_milli']);
        self::assertSame(2, (int) $rows[$dropped->id->value]['enrollment_count']);
        self::assertSame('FULL', $rows[$kept->id->value]['classification_code']);
        self::assertSame('2026-08-20', $rows[$kept->id->value]['census_on']);
        self::assertSame([], $s->sql->rows('sis_term_census_staging'));
        $view = $census->view($s->term);
        self::assertSame('complete', $view['snapshot']['status']);
        self::assertSame('2026-08-21T00:00:00-07:00', $view['snapshot']['census_at']);
        self::assertSame(2, $view['snapshot']['headcount']);
        self::assertSame(2, array_sum(array_column($view['counts'], 'students')));
        self::assertSame(
            ['student_id', 'person_id', 'institutional_id', 'given_name', 'family_name', 'program_code', 'status',
                'credits_milli', 'enrollment_count', 'classification_code', 'classification_title'],
            array_keys($view['items'][0]),
        );
        // Later drops, policy changes and reruns never change the recorded census.
        $this->at($s, '2026-09-10T09:00:00-07:00');
        $s->drops->drop($kept->id, $first->id);
        $this->bands($s->loadPolicies(), 12000);
        $before = $s->sql->rows('sis_term_census_enrollments');
        self::assertSame(['terms' => 0, 'examined' => 0, 'published' => 0], $census->run(100));
        self::assertSame($before, $s->sql->rows('sis_term_census_enrollments'));
        try {
            $census->saveDate($s->term, '2026-08-22', 1);
            self::fail('The census date changed after its snapshot was recorded.');
        } catch (ValidationException $error) {
            self::assertSame('census_on', $error->errors[0]['field']);
        }
    }

    public function testAnEarlyDropAfterTheCensusStillCountsAndAnEarlierDropDoesNot(): void
    {
        $s = new SisFixture();
        $this->bands($s->loadPolicies(), 3000);
        $this->at($s, '2026-08-03T09:00:00-07:00');
        $before = $s->student();
        $after = $s->student();
        $section = $s->section();
        $s->service->register($before->id, $section->id);
        $s->service->register($after->id, $section->id);
        $s->drops->drop($before->id, $section->id);
        $census = $this->census($s);
        $census->saveDate($s->term, '2026-08-05', 0);
        // An early drop removes current registration records, but its retained history still answers the census.
        $this->at($s, '2026-08-10T09:00:00-07:00');
        $s->drops->drop($after->id, $section->id);
        self::assertSame([], $s->sql->rows('sis_enrollments', ['student_id' => $after->id->value]));
        self::assertSame(['terms' => 1, 'examined' => 2, 'published' => 1], $census->run(100));
        $rows = $this->rows($s);
        self::assertSame([$after->id->value], array_keys($rows));
        self::assertSame('counted', $rows[$after->id->value]['status']);
        self::assertSame(1, (int) $rows[$after->id->value]['enrollment_count']);
    }

    public function testARegisteredCreditCorrectionAfterTheCensusDoesNotChangeTheCensusCredits(): void
    {
        $s = new SisFixture();
        $this->bands($s->loadPolicies(), 4000);
        $student = $s->student();
        $section = $s->section();
        $enrollment = $s->service->register($student->id, $section->id);
        $census = $this->census($s);
        $census->saveDate($s->term, '2026-08-20', 0);
        $this->at($s, '2026-08-25T09:00:00-07:00');
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $corrections = new \Domain\AcademicRecord\Service\RegisteredCreditService(
            $s->academicCredits(),
            $s->enrollmentLedger(),
            new \Infrastructure\Persistence\Repository\SqlAcademicCreditRepository($s->sql),
            $history,
            $history,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock),
        );
        $v = $corrections->view($student->id, $section->id, $enrollment->id);
        $r = $corrections->review(
            $student->id,
            $section->id,
            $enrollment->id,
            $v['expected_version'],
            $v['expected_position'],
            4500,
            'Fictional documented registration correction.',
            true
        );
        $corrections->confirm(
            $student->id,
            $section->id,
            $enrollment->id,
            new EntityId($r['operation_id']),
            $r['expected_version'],
            $r['expected_position'],
            $r['previous_registered_milli'],
            $r['registered_milli'],
            $r['reason'],
            $r['acknowledged'],
            $r['review_token']
        );
        $census->run(100);
        $row = $this->rows($s)[$student->id->value];
        self::assertSame($r['previous_registered_milli'], (int) $row['credits_milli']);
        self::assertNotSame(4500, (int) $row['credits_milli']);
        self::assertSame('PART', $row['classification_code']);
    }

    public function testBatchesResumeAndPublishTogetherAfterAnInterruptedRun(): void
    {
        $s = new SisFixture();
        $this->bands($s->loadPolicies(), 3000);
        $students = [$s->student(), $s->student(), $s->student()];
        $section = $s->section();
        foreach ($students as $student) {
            $s->service->register($student->id, $section->id);
        }
        $census = $this->census($s);
        $census->saveDate($s->term, '2026-08-20', 0);
        $this->at($s, '2026-08-22T09:00:00-07:00');
        self::assertSame(['terms' => 1, 'examined' => 2, 'published' => 0], $census->run(2));
        $view = $census->view($s->term);
        self::assertSame('in_progress', $view['snapshot']['status']);
        self::assertSame([], $view['items']);
        self::assertSame([], $s->sql->rows('sis_term_census_enrollments'));
        self::assertCount(2, $s->sql->rows('sis_term_census_staging'));
        $failing = new class (new SqlTermCensusRepository($s->sql)) implements TermCensusRepository {
            public function __construct(private TermCensusRepository $inner)
            {
            }

            public function term(EntityId $term): array
            {
                return $this->inner->term($term);
            }

            public function terms(string $search, int $offset, int $limit): array
            {
                return $this->inner->terms($search, $offset, $limit);
            }

            public function lockTerm(EntityId $term): void
            {
                $this->inner->lockTerm($term);
            }

            public function censusDate(EntityId $term): ?array
            {
                return $this->inner->censusDate($term);
            }

            public function saveCensusDate(
                EntityId $term,
                ?string $censusOn,
                int $version,
                string $actor,
                string $at,
            ): void {
                $this->inner->saveCensusDate($term, $censusOn, $version, $actor, $at);
            }

            public function dueTerms(string $before, int $limit): array
            {
                return $this->inner->dueTerms($before, $limit);
            }

            public function snapshot(EntityId $term): ?array
            {
                return $this->inner->snapshot($term);
            }

            public function startSnapshot(array $snapshot): void
            {
                $this->inner->startSnapshot($snapshot);
            }

            public function students(EntityId $term, ?string $after, int $limit): array
            {
                return $this->inner->students($term, $after, $limit);
            }

            public function primaryProgram(EntityId $student): ?array
            {
                return $this->inner->primaryProgram($student);
            }

            public function stage(array $row): void
            {
                $this->inner->stage($row);
            }

            public function advance(string $snapshot, ?string $cursor, int $examined): void
            {
                $this->inner->advance($snapshot, $cursor, $examined);
            }

            public function publish(string $snapshot, string $at): int
            {
                throw new \RuntimeException('Simulated interruption before publishing.');
            }

            public function counts(string $snapshot): array
            {
                return $this->inner->counts($snapshot);
            }

            public function rows(string $snapshot, int $offset, int $limit): array
            {
                return $this->inner->rows($snapshot, $offset, $limit);
            }
        };
        $staged = $s->sql->rows('sis_term_census_staging');
        $snapshot = $s->sql->rows('sis_term_census_snapshots');
        try {
            $this->census($s, $failing)->run(10);
            self::fail('The simulated interruption did not stop the run.');
        } catch (\RuntimeException) {
        }
        self::assertSame($staged, $s->sql->rows('sis_term_census_staging'));
        self::assertSame($snapshot, $s->sql->rows('sis_term_census_snapshots'));
        self::assertSame(['terms' => 1, 'examined' => 1, 'published' => 1], $census->run(10));
        self::assertCount(3, $s->sql->rows('sis_term_census_enrollments'));
        self::assertSame([], $s->sql->rows('sis_term_census_staging'));
        self::assertSame(3, $census->view($s->term)['snapshot']['headcount']);
        self::assertSame(['terms' => 0, 'examined' => 0, 'published' => 0], $census->run(10));
    }

    public function testReportStudioListsOnlyCompletedCensusRows(): void
    {
        $s = new SisFixture();
        $this->bands($s->loadPolicies(), 3000);
        $section = $s->section();
        foreach ([$s->student(), $s->student()] as $student) {
            $s->service->register($student->id, $section->id);
        }
        $census = $this->census($s);
        $census->saveDate($s->term, '2026-08-20', 0);
        $this->at($s, '2026-08-22T09:00:00-07:00');
        $reports = new \Domain\Reporting\Service\RelationalReportService(
            new \Infrastructure\Persistence\Repository\SqlReportRepository($s->sql, $s->clock),
            new \Infrastructure\Persistence\Repository\SqlRelationalReportRepository($s->sql),
            new \Infrastructure\Reporting\SqlRelationalReportSource($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->dropCipher,
            $s->clock,
            $s->reportLifecycles(),
        );
        $definition = ['dataset' => 'census_enrollment', 'columns' => [
            ['field' => 'term_code', 'label' => 'Term', 'aggregate' => 'none'],
            ['field' => 'classification_code', 'label' => 'Load', 'aggregate' => 'none'],
            ['field' => 'student_id', 'label' => 'Students', 'aggregate' => 'count_distinct'],
            ['field' => 'registered_credits', 'label' => 'Credits', 'aggregate' => 'sum'],
        ]];
        $census->run(1);
        self::assertSame([], $reports->preview($definition, 0)['items']);
        $census->run(10);
        $rows = $reports->preview($definition, 0)['items'];
        self::assertCount(1, $rows);
        self::assertSame(['2026FA', 'FULL', 2], [$rows[0]['c0'], $rows[0]['c1'], $rows[0]['c2']]);
        $catalog = \Infrastructure\Reporting\AcademicReportSchema::datasets()['census_enrollment'];
        self::assertSame('sis_term_census_enrollments', $catalog['table']);
        self::assertArrayNotHasKey('person_id', $catalog['fields']);
    }

    public function testTermsWithoutACensusDateAreSkippedAndReadsNeedStudentAccess(): void
    {
        $s = new SisFixture();
        $s->service->register($s->student()->id, $s->section()->id);
        $census = $this->census($s);
        $this->at($s, '2026-12-30T09:00:00-08:00');
        self::assertSame(['terms' => 0, 'examined' => 0, 'published' => 0], $census->run(100));
        self::assertSame([], $s->sql->rows('sis_term_census_snapshots'));
        self::assertSame('2026FA', $census->terms('2026f')['items'][0]['code']);
        self::assertSame([], $census->terms('NONE')['items']);
        $s->access->staff = false;
        $this->expectException(AccessDeniedException::class);
        $census->view($s->term);
    }
}
