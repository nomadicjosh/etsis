<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\StudentCohortJourneySetup;

final class StudentCohortReadContractTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/StudentCohortJourneySetup.php';
    }

    private function fixture(): array
    {
        $f = new SisFixture();
        $student = $f->student();
        $assignment = $f->programStatusLedger()->primaryAssignment($student)->id;
        return [$f, $student->id, $assignment, StudentCohortJourneySetup::create($f)];
    }

    private function decide(SisFixture $f, EntityId $student, EntityId $assignment, string $catalog): array
    {
        $source = $f->studentCatalogs()->view($student, $assignment);
        $plan = $f->studentCatalogs()->review(
            $student,
            $assignment,
            new EntityId($catalog),
            $source['version'],
            'Fictional protected cohort decision.'
        );
        return $f->studentCatalogs()->commit(
            $student,
            $assignment,
            new EntityId($catalog),
            new EntityId($plan['operation_id']),
            $source['version'],
            'Fictional protected cohort decision.',
            $plan['review_token']
        );
    }

    public function testBoundSourceChoicesReviewAndOriginalReceiptDoNotInventOrReplaceHistory(): void
    {
        [$f, $student, $assignment, $ids] = $this->fixture();
        $events = $f->sql->rows('sis_history_events', [], 100);
        $source = $f->studentCatalogs()->view($student, $assignment);
        self::assertSame($student->value, $source['student_id']);
        self::assertSame($assignment->value, $source['assignment_id']);
        self::assertSame(0, $source['stream_version']);
        $choices = $f->studentCatalogs()->choices($student, $assignment);
        self::assertSame($source['student_id'], $choices['student_id']);
        self::assertSame($source['assignment_id'], $choices['assignment_id']);
        self::assertSame($f->program->value, $choices['program_id']);
        self::assertNull($choices['after']);
        $plan = $f->studentCatalogs()->review(
            $student,
            $assignment,
            new EntityId($ids['cohort_a']),
            $source['version'],
            'Fictional protected cohort decision.'
        );
        self::assertSame($student->value, $plan['student_id']);
        self::assertSame($assignment->value, $plan['assignment_id']);
        self::assertSame(0, $plan['stream_version']);
        self::assertSame($events, $f->sql->rows('sis_history_events', [], 100));
        $commit = fn(): array => $f->studentCatalogs()->commit(
            $student,
            $assignment,
            new EntityId($ids['cohort_a']),
            new EntityId($plan['operation_id']),
            $source['version'],
            'Fictional protected cohort decision.',
            $plan['review_token']
        );
        $accepted = $commit();
        self::assertSame($plan['operation_id'], $accepted['operation_id']);
        self::assertSame($student->value, $accepted['student_id']);
        self::assertSame($assignment->value, $accepted['assignment_id']);
        $this->decide($f, $student, $assignment, $ids['cohort_b']);
        $later = $f->sql->rows('sis_history_events', [], 100);
        self::assertSame($accepted, $commit());
        self::assertSame($ids['cohort_b'], $f->studentCatalogs()->view($student, $assignment)['current']['catalog_id']);
        self::assertSame($later, $f->sql->rows('sis_history_events', [], 100));
    }

    public function testCohortChoicesRejectChangedPublicationLabels(): void
    {
        [$f, $student, $assignment, $ids] = $this->fixture();
        $catalogs = $f->studentCatalogs();
        $choices = $catalogs->choices($student, $assignment);
        $after = new EntityId($choices['items'][0]['catalog_id']);
        self::assertSame($after->value, $catalogs->choices($student, $assignment, $after)['after']);
        $f->sql->update('sis_program_catalogs', ['program_title' => 'Fictional changed title'], [
            'id' => $ids['cohort_b'],
        ]);
        $this->expectException(CorruptHistoryException::class);
        $catalogs->choices($student, $assignment);
    }

    public function testFrozenCohortPagesAreBoundAndDoNotIncludeLaterProtectedDecisions(): void
    {
        [$f, $student, $assignment, $ids] = $this->fixture();
        for ($n = 0; $n < 12; $n++) {
            $this->decide($f, $student, $assignment, $ids[$n % 2 ? 'cohort_b' : 'cohort_a']);
        }
        $page = $f->studentCatalogs()->history($student, $assignment);
        self::assertSame($student->value, $page['student_id']);
        self::assertSame($assignment->value, $page['assignment_id']);
        self::assertSame($f->program->value, $page['program_id']);
        self::assertCount(9, $page['items']);
        $this->decide($f, $student, $assignment, $ids['cohort_a']);
        $later = $f->sql->rows('sis_history_events', [], 100);
        $next = $f->studentCatalogs()->history($student, $assignment, $page['next_cursor']);
        self::assertCount(3, $next['items']);
        self::assertSame($page['stream_version'] + 1, $next['stream_version']);
        self::assertStringNotContainsString('protected cohort decision', json_encode($next, JSON_THROW_ON_ERROR));
        self::assertSame($later, $f->sql->rows('sis_history_events', [], 100));
    }

    public function testModernReceiptsAreExcludedButTheirSparseContinuationStillAdvances(): void
    {
        [$f, $student, $assignment, $ids] = $this->fixture();
        for ($n = 0; $n < 52; $n++) {
            $this->decide($f, $student, $assignment, $ids[$n % 2 ? 'cohort_b' : 'cohort_a']);
        }
        $page = $f->studentCatalogs()->history($student, $assignment);
        self::assertSame([], $page['earlier_receipts']);
        self::assertNotNull($page['next_after']);
        $next = $f->studentCatalogs()->history($student, $assignment, after: new EntityId($page['next_after']));
        self::assertNull($next['next_after']);
        self::assertSame([], $next['earlier_receipts']);
        self::assertNotSame($page['next_after'], $next['next_after']);
    }
    public function testAnActualEarlierReceiptRetainsItsSeparateCuratedReadContract(): void
    {
        $f = new SisFixture();
        $ids = StudentCohortJourneySetup::create($f);
        $release = $f->sql->one('sis_program_catalogs', ['id' => $ids['cohort_a']]);
        $term = $f->sql->rows('sis_term_calendar', ['academic_year_id' => $release['year_id']], 1)[0];
        $person = $f->legacyPerson($f->user(), 'Fictional', 'Earlier cohort learner');
        $application = $f->legacyApplication($person->id, $f->program, new EntityId($term['id']));
        $f->legacyAdmissionDecision($application->id, true);
        // Explicit earlier untracked entry, with its genuine enrollment receipt; no event is inferred.
        $student = $f->legacyStudent($application->id);
        $assignment = $f->programStatusLedger()->primaryAssignment($student)->id;
        $events = $f->sql->rows('sis_history_events', [], 100);
        $page = $f->studentCatalogs()->history($student->id, $assignment);
        self::assertSame([], $page['items']);
        self::assertCount(1, $page['earlier_receipts']);
        self::assertSame('2031-2032', $page['earlier_receipts'][0]['year_code']);
        self::assertIsInt($page['earlier_receipts'][0]['catalog_revision']);
        self::assertSame(['year_code', 'catalog_revision', 'recorded_at'], array_keys($page['earlier_receipts'][0]));
        self::assertSame($events, $f->sql->rows('sis_history_events', [], 100));
    }
}
