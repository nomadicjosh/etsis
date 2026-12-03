<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MatriculationCompletionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function application(\SisFixture $s): object
    {
        $person = $s->legacyPerson($s->user(), 'Fictional', 'Prospect');
        $a = $s->legacyApplication($person->id, $s->program, $s->term);
        $s->legacyAdmissionDecision($a->id, true);
        return $s->admissions->application($a->id);
    }

    public static function completionChanges(): array
    {
        return ['identity' => ['identity'], 'linked account' => ['owner'], 'program label' => ['program'],
            'entry term label' => ['term'], 'review expired' => ['expiry'], 'institution date' => ['date'],
            'actor' => ['actor'], 'authority' => ['permission'], 'student projection' => ['student'],
            'application position' => ['application'], 'later activity decision' => ['activity'],
            'offer policy' => ['policy']];
    }

    #[DataProvider('completionChanges')]
    public function testAChangedCompletionCannotAcceptTheMatriculation(string $change): void
    {
        $s = new \SisFixture();
        $a = $this->application($s);
        $review = $s->matriculationService()->review($a->id, 'Fictional initial matriculation.');
        $replacement = $s->user();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (
            $actor,
            $action,
            $student
        ) use (
            $s,
            $a,
            $change,
            $replacement,
        ): void {
            if ($change === 'identity') {
                $s->sql->update(
                    'sis_persons',
                    ['given_name' => 'Changed fictional name'],
                    ['id' => $a->personId->value]
                );
            } elseif ($change === 'owner') {
                $s->sql->update(
                    'sis_persons',
                    ['owner_user_id' => $replacement->value],
                    ['id' => $a->personId->value]
                );
            } elseif ($change === 'program') {
                $s->sql->update(
                    'sis_programs',
                    ['title' => 'Changed fictional program'],
                    ['id' => $a->programId->value]
                );
            } elseif ($change === 'term') {
                $s->sql->update('sis_terms', ['code' => 'FICT/CHANGED'], ['id' => $a->entryTermId->value]);
            } elseif ($change === 'expiry') {
                $s->clock->time = $s->clock->time->modify('+21 minutes');
            } elseif ($change === 'date') {
                $s->clock->time = $s->clock->time->modify('+1 day');
            } elseif ($change === 'actor') {
                $s->access->actor = $replacement;
            } elseif ($change === 'permission') {
                $s->access->staff = false;
            } elseif ($change === 'student') {
                $s->sql->update('sis_students', ['active' => 0], ['id' => $student->value]);
            } elseif ($change === 'activity') {
                $record = $s->admissions->student($student);
                $revision = hash('sha256', json_encode([$student->value, $record->personId->value,
                    $record->programId->value, $record->entryTermId->value, $record->active], JSON_THROW_ON_ERROR));
                $review = $s->activityService()->review(
                    $student,
                    false,
                    $s->clock->now()->format('Y-m-d'),
                    'Fictional concurrent activity decision.',
                    $revision
                );
                $s->activityService()->commit($student, $review['review_token']);
            } elseif ($change === 'policy') {
                $policy = $s->admissionPolicy()->offers();
                $s->admissionPolicyService()->save('offers', true, $policy['revision']);
            } else {
                $s->sql->update('sis_applications', ['version' => $a->version + 2], ['id' => $a->id->value]);
            }
        });
        $tables = ['sis_applications', 'sis_students', 'sis_student_programs', 'sis_student_catalogs',
            'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_audit', 'sis_persons',
            'sis_programs', 'sis_terms', 'sis_admission_policy'];
        $before = array_map($s->sql->rows(...), $tables);
        try {
            $s->matriculationService($audit)->commit($a->id, $review['review_token']);
            self::fail('A changed matriculation completion was accepted.');
        } catch (
            \Domain\Shared\Exception\ConcurrentModificationException
            | \Domain\Shared\Exception\AccessDeniedException
            | \Domain\Shared\Exception\ValidationException
            | \Domain\Shared\EventSourcing\CorruptHistoryException $failure
        ) {
            self::assertSame($before, array_map($s->sql->rows(...), $tables));
        }
    }

    private function linkYear(\SisFixture $s): EntityId
    {
        $id = EntityId::generate();
        $s->sql->insert('sis_catalog_years', ['id' => $id->value, 'code' => '2026-2027', 'title' => 'Fictional cohort',
            'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31', 'published' => 1]);
        $s->sql->insert('sis_academic_years', ['id' => $id->value, 'start_year' => 2026, 'end_year' => 2027,
            'code' => '2026-2027', 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31', 'legacy' => 0]);
        $s->sql->insert('sis_term_calendar', ['id' => $s->term->value, 'academic_year_id' => $id->value,
            'kind' => 'standard', 'name' => 'Fictional fall', 'version' => 0]);
        return $id;
    }

    public static function cohortChanges(): array
    {
        return ['mapping' => ['mapping'], 'binding' => ['binding'], 'curriculum revision' => ['release'],
            'year label' => ['year']];
    }

    #[DataProvider('cohortChanges')]
    public function testChangedCohortCompletionRollsBackTheDerivedCurriculumAndEveryCreationFact(string $change): void
    {
        $s = new \SisFixture();
        $year = $this->linkYear($s);
        $a = $this->application($s);
        $review = $s->matriculationService()->review($a->id, 'Fictional reviewed cohort.');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($s, $year, $change): void {
            if ($change === 'mapping') {
                $s->sql->update('sis_term_calendar', ['academic_year_id' => null], ['id' => $s->term->value]);
            } elseif ($change === 'binding') {
                $s->sql->execute('DELETE FROM sis_student_catalogs');
            } elseif ($change === 'release') {
                $binding = $s->sql->rows('sis_student_catalogs')[0];
                $s->sql->update('sis_program_catalogs', ['revision' => 999], ['id' => $binding['catalog_id']]);
            } else {
                $s->sql->update('sis_academic_years', ['code' => 'FICT/CHANGED'], ['id' => $year->value]);
            }
        });
        $tables = ['sis_applications', 'sis_students', 'sis_student_programs', 'sis_student_catalogs',
            'sis_program_catalogs', 'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_audit',
            'sis_term_calendar', 'sis_academic_years'];
        $before = array_map($s->sql->rows(...), $tables);
        try {
            $s->matriculationService($audit)->commit($a->id, $review['review_token']);
            self::fail('A changed initial curriculum source was accepted.');
        } catch (
            \Domain\Shared\Exception\ConcurrentModificationException
            | \Domain\Shared\EventSourcing\CorruptHistoryException $failure
        ) {
            self::assertSame($before, array_map($s->sql->rows(...), $tables));
        }
    }

    public function testChangingOnlyTheCanonicalLinkedAccountInvalidatesAnUnconfirmedReview(): void
    {
        $s = new \SisFixture();
        $a = $this->application($s);
        $review = $s->matriculationService()->review($a->id, 'Fictional linked account context.');
        $s->sql->update('sis_persons', ['owner_user_id' => $s->user()->value], ['id' => $a->personId->value]);
        $before = $s->sql->rows('sis_history_events');
        try {
            $s->matriculationService()->commit($a->id, $review['review_token']);
            self::fail('The changed linked account was accepted.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame([], $s->sql->rows('sis_students'));
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
    }
}
