<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\AdvisingAppointmentsFixture;
use Tests\Support\AdvisingUpdatesFixture;
use DateTimeImmutable;
use Domain\Advising\Service\AdvisingRetention;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAdvisingRetentionRepository;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use SisFixture;

/**
 * Advising records are listed for review after the retention period, deleted only after a reviewed approval, and
 * never while the student is enrolled or on a legal hold. Event-backed history is never touched.
 */
final class AdvisingRetentionTest extends TestCase
{
    private const string QUEUE = 'sis_advising_retention_queue';
    private const string DECISIONS = 'sis_advising_retention_decisions';
    private const string HOLDS = 'sis_advising_legal_holds';
    private const array HISTORY = ['sis_history_events', 'sis_history_streams', 'sis_history_operations'];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/AdvisingAppointmentsFixture.php';
        require_once dirname(__DIR__) . '/Support/AdvisingUpdatesFixture.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261227000003_CreateSisAdvisingRetention.php';
    }

    public function testRetentionIsMeasuredFromTheLaterOfLastEnrollmentAndNewestRecordToTheDay(): void
    {
        [$s, $student] = $this->student('2026-12-15');
        $service = $this->service($s);
        $this->at($s, '2031-12-14');
        self::assertSame(['examined' => 1, 'queued' => 0, 'removed' => 0, 'wrapped' => true], $service->scan(50));
        self::assertSame([], $s->sql->rows(self::QUEUE));
        $this->at($s, '2031-12-15');
        self::assertSame(1, $service->scan(50)['queued']);
        $row = $s->sql->one(self::QUEUE, ['student_id' => $student->value]);
        self::assertSame(['pending', '2026-12-15', '2026-08-11', '2031-12-15', '2026-08-10'], [$row['state'],
            $row['last_enrolled_on'], $row['latest_record_on'], $row['eligible_on'], $row['earliest_on']]);
        self::assertSame([1, 1, 1], [(int) $row['checkins'], (int) $row['appointments'], (int) $row['updates']]);

        // A later advising record moves the date when it is newer than the last enrollment.
        [$t, $other] = $this->student('2026-01-10');
        $this->at($t, '2031-08-10');
        $this->service($t)->scan(50);
        self::assertSame([], $t->sql->rows(self::QUEUE));
        $this->at($t, '2031-08-11');
        $this->service($t)->scan(50);
        self::assertSame('2031-08-11', $t->sql->one(self::QUEUE, ['student_id' => $other->value])['eligible_on']);
    }

    public function testTheScanNeverDeletesIsIdempotentAndSkipsEnrolledAndHeldStudents(): void
    {
        [$s, $student] = $this->student('2026-12-15');
        $service = $this->service($s);
        $this->at($s, '2032-01-10');
        $records = $this->records($s);
        $history = $this->history($s);
        $service->scan(50);
        $service->scan(50);
        self::assertCount(1, $s->sql->rows(self::QUEUE));
        self::assertSame(1, (int) $s->sql->one(self::QUEUE, ['student_id' => $student->value])['version']);
        self::assertSame($records, $this->records($s));
        self::assertSame($history, $this->history($s));

        // Enrolled again: the listing is removed on the next scan.
        $this->enroll($s, $student, '2032-05-15', 'N');
        self::assertSame(1, $service->scan(50)['removed']);
        self::assertSame([], $s->sql->rows(self::QUEUE));

        // A never-enrolled student is measured from the newest advising record.
        [$u, $never] = $this->student(null);
        $this->at($u, '2031-08-11');
        $this->service($u)->scan(50);
        $row = $u->sql->one(self::QUEUE, ['student_id' => $never->value]);
        self::assertSame([null, '2031-08-11'], [$row['last_enrolled_on'], $row['eligible_on']]);

        // A legal hold removes the listing at once and keeps it off the list.
        $hold = $this->service($u)->placeHold(
            $this->institutionalId($u, $never),
            'Fictional litigation hold.',
            EntityId::generate(),
        );
        self::assertSame([], $u->sql->rows(self::QUEUE));
        $this->service($u)->scan(50);
        self::assertSame([], $u->sql->rows(self::QUEUE));
        self::assertSame('active', $hold['state']);
    }

    public function testApprovedDeletionRemovesContentKeepsADispositionRecordAndLeavesHistoryIntact(): void
    {
        [$s, $student, $f] = $this->student('2026-12-15');
        $service = $this->service($s);
        $this->at($s, '2032-01-10');
        $service->scan(50);
        $queue = $s->sql->one(self::QUEUE, ['student_id' => $student->value]);
        $history = $this->history($s);
        $checkin = $s->sql->one('sis_advising_checkins', ['student_id' => $student->value])['id'];
        self::assertNotSame([], $s->sql->rows('sis_advising_recovery_copies', ['record_id' => $checkin]));
        $id = new EntityId($queue['id']);
        $reason = 'Fictional: past the approved retention period.';
        $reviewed = $service->review($id, (int) $queue['version'], 'dispose', $reason);
        self::assertSame([1, 1, 1], [$reviewed['item']['checkins'], $reviewed['item']['appointments'],
            $reviewed['item']['updates']]);
        self::assertSame($this->records($s), $this->records($s));
        self::assertCount(1, $s->sql->rows('sis_advising_checkins', ['student_id' => $student->value]));
        $operation = new EntityId($reviewed['operation_id']);
        $service->confirm($id, (int) $queue['version'], 'dispose', $reason, $operation, $reviewed['review_token']);
        $service->confirm($id, (int) $queue['version'], 'dispose', $reason, $operation, $reviewed['review_token']);

        self::assertSame([0, 0, 0], $this->counts($s, $student));
        self::assertSame([], $s->sql->rows('sis_advising_recovery_copies', ['record_id' => $checkin]));
        self::assertSame($history, $this->history($s));
        self::assertNotSame([], $s->sql->rows('sis_student_advisors', ['student_id' => $student->value]));
        self::assertSame('disposed', $s->sql->one(self::QUEUE, ['id' => $queue['id']])['state']);
        $decisions = $s->sql->rows(self::DECISIONS);
        self::assertCount(1, $decisions);
        $json = json_encode($decisions, JSON_THROW_ON_ERROR);
        foreach (
            ['Fictional: past', 'Fictional student-visible next step', 'Fictional protected note',
            'Fictional meeting instructions'] as $private
        ) {
            self::assertStringNotContainsString($private, $json);
        }
        self::assertSame(['dispose', 1, 1, 1, '2026-08-10', '2026-08-11', '2026-12-15', 5], [
            $decisions[0]['action'], (int) $decisions[0]['checkins'], (int) $decisions[0]['appointments'],
            (int) $decisions[0]['updates'], $decisions[0]['earliest_on'], $decisions[0]['latest_record_on'],
            $decisions[0]['last_enrolled_on'], (int) $decisions[0]['policy_years'],
        ]);
        self::assertSame(['action' => 'dispose', 'checkins' => 1], array_intersect_key(
            $service->resolved($id, (int) $queue['version'], 'dispose', $reason, $operation),
            ['action' => true, 'checkins' => true],
        ));
        $actions = array_column($s->audit->forSubject($student), 'action');
        self::assertSame(1, count(array_keys($actions, 'advising.records_disposed', true)));

        // Owner and staff views read live records only, and explain the gap on the finished page.
        $listing = $f->checkins()->listing($student, $f->pursuit, 'staff', true);
        self::assertSame([[], true], [$listing['items'], $listing['retention_removed']]);
        self::assertFalse($f->checkins()->listing($student, $f->pursuit, 'staff')['retention_removed']);
        // The same reference cannot be reused for a different decision.
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm($id, (int) $queue['version'], 'keep', $reason, $operation, $reviewed['review_token'], 2);
    }

    public function testApprovalRechecksEligibilityHoldsAndChangesAtConfirmation(): void
    {
        [$s, $student, $f] = $this->student('2026-12-15');
        $service = $this->service($s);
        $this->at($s, '2032-01-10');
        $service->scan(50);
        $queue = $s->sql->one(self::QUEUE, ['student_id' => $student->value]);
        $id = new EntityId($queue['id']);
        $version = (int) $queue['version'];
        $reviewed = $service->review($id, $version, 'dispose', 'Fictional reason.');
        $operation = new EntityId($reviewed['operation_id']);

        // A legal hold placed after the review blocks the approval.
        $hold = $service->placeHold($this->institutionalId($s, $student), 'Fictional hold.', EntityId::generate());
        $this->rejects(fn () => $service->confirm(
            $id,
            $version,
            'dispose',
            'Fictional reason.',
            $operation,
            $reviewed['review_token']
        ), RecordNotFoundException::class);
        self::assertSame([1, 1, 1], $this->counts($s, $student));
        // Released by the same person, who then cannot approve deletion themselves.
        $service->releaseHold(
            new EntityId($hold['hold_id']),
            $hold['version'],
            'Fictional release.',
            EntityId::generate(),
        );
        $service->scan(50);
        $queue = $s->sql->one(self::QUEUE, ['student_id' => $student->value]);
        $this->rejects(
            fn () => $service->review(new EntityId($queue['id']), (int) $queue['version'], 'dispose', 'Fictional.'),
            AccessDeniedException::class,
        );
        // Keeping longer is still allowed for them.
        $kept = $service->review(new EntityId($queue['id']), (int) $queue['version'], 'keep', 'Fictional keep.', 2);
        $service->confirm(
            new EntityId($queue['id']),
            (int) $queue['version'],
            'keep',
            'Fictional keep.',
            new EntityId($kept['operation_id']),
            $kept['review_token'],
            2
        );
        self::assertSame(['kept', '2034-01-10'], array_values(array_intersect_key(
            $s->sql->one(self::QUEUE, ['student_id' => $student->value]),
            ['state' => true, 'keep_until' => true],
        )));
        $service->scan(50);
        self::assertSame('kept', $s->sql->one(self::QUEUE, ['student_id' => $student->value])['state']);
        $this->at($s, '2034-01-10');
        $service->scan(50);
        $queue = $s->sql->one(self::QUEUE, ['student_id' => $student->value]);
        self::assertSame('pending', $queue['state']);

        // A newer record after the review changes what would be deleted.
        $reviewed = $service->review(new EntityId($queue['id']), (int) $queue['version'], 'keep', 'Fictional.', 1);
        $f->record();
        $this->rejects(
            fn () => $service->confirm(
                new EntityId($queue['id']),
                (int) $queue['version'],
                'keep',
                'Fictional.',
                new EntityId($reviewed['operation_id']),
                $reviewed['review_token'],
                1
            ),
            ConcurrentModificationException::class
        );
        // A stale version is refused as well.
        $this->rejects(fn () => $service->review(
            new EntityId($queue['id']),
            (int) $queue['version'] + 5,
            'keep',
            'Fictional.',
            1
        ), ConcurrentModificationException::class);
    }

    public function testDutiesWorkspaceAndStudentReadAreAllRequired(): void
    {
        [$s, $student] = $this->student('2026-12-15');
        $service = $this->service($s);
        $this->at($s, '2032-01-10');
        $service->scan(50);
        $queue = $s->sql->one(self::QUEUE, ['student_id' => $student->value]);
        $s->access->staff = false;
        $base = ['admin:dashboard', 'sis:student:read'];
        foreach ([[], [AdvisingRetention::RETENTION, 'sis:student:read'], [AdvisingRetention::LEGAL_HOLD]] as $grants) {
            $s->access->grants = $grants;
            $this->rejects(fn () => $service->page(), AccessDeniedException::class);
        }
        $s->access->grants = [...$base, AdvisingRetention::LEGAL_HOLD];
        $page = $service->page();
        self::assertSame([false, true, []], [$page['can_decide'], $page['can_hold'], $page['queue']]);
        $this->rejects(fn () => $service->review(
            new EntityId($queue['id']),
            (int) $queue['version'],
            'dispose',
            'Fictional.'
        ), AccessDeniedException::class);
        $this->rejects(fn () => $service->savePolicy(7, 1), AccessDeniedException::class);
        $s->access->grants = [...$base, AdvisingRetention::RETENTION];
        $this->rejects(fn () => $service->placeHold(
            $this->institutionalId($s, $student),
            'Fictional.',
            EntityId::generate()
        ), AccessDeniedException::class);
        $page = $service->page();
        self::assertSame([true, false, 1, 5], [$page['can_decide'], $page['can_hold'], count($page['queue']),
            $page['policy']['years']]);
        $json = json_encode($page, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('Fictional', $json);
        // Reading the queue records nothing.
        self::assertSame([], array_filter(
            array_column($s->audit->forSubject($student), 'action'),
            static fn (string $a): bool => str_contains($a, 'retention') || str_contains($a, 'records_'),
        ));

        // The period is validated, versioned and audited.
        $this->rejects(fn () => $service->savePolicy(0, 1), ValidationException::class);
        $service->savePolicy(7, 1);
        $this->rejects(fn () => $service->savePolicy(8, 1), ConcurrentModificationException::class);
        self::assertSame(7, $service->page()['policy']['years']);
        self::assertContains(
            'advising.retention_policy_changed',
            array_column($s->audit->forSubject(new EntityId(AdvisingRetention::policyId())), 'action'),
        );
        // A longer period takes the student off the list on the next scan, and an approval is refused before that.
        $this->rejects(fn () => $service->review(
            new EntityId($queue['id']),
            (int) $queue['version'],
            'dispose',
            'Fictional.'
        ), ConcurrentModificationException::class);
        self::assertSame(1, $service->scan(50)['removed']);
    }

    public function testLegalHoldsAreUniqueRetrySafeAndSealTheirReasons(): void
    {
        [$s, $student] = $this->student('2026-12-15');
        $service = $this->service($s);
        $institutional = $this->institutionalId($s, $student);
        $operation = EntityId::generate();
        $first = $service->placeHold($institutional, 'Fictional subpoena.', $operation);
        self::assertSame($first, $service->placeHold($institutional, 'Fictional subpoena.', $operation));
        $this->rejects(
            fn () => $service->placeHold($institutional, 'Other reason.', $operation),
            ConcurrentModificationException::class
        );
        $this->rejects(
            fn () => $service->placeHold($institutional, 'Fictional second.', EntityId::generate()),
            ValidationException::class
        );
        $this->rejects(
            fn () => $service->placeHold('NO-SUCH-ID', 'Fictional.', EntityId::generate()),
            ValidationException::class
        );
        self::assertCount(1, $s->sql->rows(self::HOLDS));
        self::assertStringNotContainsString('subpoena', json_encode($s->sql->rows(self::HOLDS), JSON_THROW_ON_ERROR));
        $hold = new EntityId($first['hold_id']);
        $release = EntityId::generate();
        $this->rejects(
            fn () => $service->releaseHold($hold, 9, 'Fictional.', $release),
            ConcurrentModificationException::class
        );
        $released = $service->releaseHold($hold, 1, 'Fictional matter closed.', $release);
        self::assertSame($released, $service->releaseHold($hold, 1, 'Fictional matter closed.', $release));
        self::assertSame(['released', 2], [$released['state'], $released['version']]);
        $actions = array_column($s->audit->forSubject($student), 'action');
        self::assertSame(['advising.legal_hold_placed', 'advising.legal_hold_released'], array_values(array_filter(
            $actions,
            static fn (string $a): bool => str_starts_with($a, 'advising.legal_hold'),
        )));
    }

    public function testMigrationIsRepeatableAddsUngrantedDutiesAndRefusesRollback(): void
    {
        $s = new SisFixture();
        $migration = new \CreateSisAdvisingRetention('20261227000003');
        $migration->setObjectMap(new \ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        $migration->up();
        $migration->up();
        self::assertCount(1, $s->sql->rows('sis_advising_retention_policy'));
        self::assertSame(5, (int) $s->sql->one('sis_advising_retention_policy', [])['years']);
        foreach ([AdvisingRetention::RETENTION, AdvisingRetention::LEGAL_HOLD] as $name) {
            $permission = $s->sql->one('sis_access_permissions', ['name' => $name]);
            self::assertSame(1, (int) $permission['is_system']);
            self::assertSame([], $s->sql->rows('sis_access_role_permissions', ['permission_id' => $permission['id']]));
        }
        $this->expectException(\LogicException::class);
        $migration->down();
    }

    public function testRealRoutesArePrivateIdempotentAndNeedTheirDuties(): void
    {
        $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-d', 'memory_limit=128M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-advising-retention']);
        $process->setTimeout(30);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
        self::assertStringContainsString('one deletion, 403 without duties', $process->getOutput());
    }

    /** @return array{0:SisFixture,1:EntityId,2:AdvisingUpdatesFixture} */
    private function student(?string $termEnds): array
    {
        $s = new SisFixture();
        $a = new AdvisingAppointmentsFixture($s);
        $a->schedule();
        $f = new AdvisingUpdatesFixture($s);
        $f->student = $a->student;
        $f->pursuit = $a->pursuit;
        $f->owner = $a->owner;
        $f->person = new EntityId($s->sql->one('sis_students', ['id' => $a->student->value])['person_id']);
        $f->record();
        if ($termEnds !== null) {
            $this->enroll($s, $a->student, $termEnds, 'A');
        }
        return [$s, $a->student, $f];
    }

    private function enroll(SisFixture $s, EntityId $student, string $termEnds, string $status): void
    {
        $term = EntityId::generate()->value;
        $template = $s->sql->one('sis_terms', ['id' => $s->term->value]);
        $s->sql->insert('sis_terms', [...$template, 'id' => $term, 'code' => 'FT' . substr($term, -8),
            'starts_on' => substr($termEnds, 0, 4) . '-01-05', 'ends_on' => $termEnds,
            'add_drop_ends_on' => substr($termEnds, 0, 4) . '-01-12']);
        $section = $s->section();
        $row = [
            'id' => EntityId::generate()->value, 'student_id' => $student->value, 'section_id' => $section->id->value,
            'term_id' => $term, 'status' => $status, 'registered_at' => '2026-01-05T10:00:00Z',
            'status_at' => '2026-01-05T10:00:00Z', 'version' => 1,
        ];
        $template = $s->sql->rows('sis_enrollments', [], 1)[0] ?? null;
        $s->sql->insert('sis_enrollments', $template === null ? $row : [...$template, ...$row]);
    }

    private function at(SisFixture $s, string $day): void
    {
        $s->clock->time = new DateTimeImmutable($day . 'T09:00:00-08:00');
    }

    private function service(SisFixture $s): AdvisingRetention
    {
        return new AdvisingRetention(
            new SqlAdvisingRetentionRepository($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            $s->dropCipher,
        );
    }

    private function institutionalId(SisFixture $s, EntityId $student): string
    {
        $person = $s->sql->one('sis_students', ['id' => $student->value])['person_id'];
        return (string) $s->sql->one('sis_person_identifiers', ['person_id' => $person])['institutional_id'];
    }

    /** @return list<int> */
    private function counts(SisFixture $s, EntityId $student): array
    {
        return array_map(
            static fn (string $table): int => count($s->sql->rows($table, ['student_id' => $student->value])),
            ['sis_advising_checkins', 'sis_advising_appointments', 'sis_advising_updates'],
        );
    }

    private function records(SisFixture $s): string
    {
        return hash('sha256', json_encode(array_map(
            $s->sql->rows(...),
            ['sis_advising_checkins', 'sis_advising_appointments', 'sis_advising_updates',
                'sis_advising_recovery_copies'],
        ), JSON_THROW_ON_ERROR));
    }

    private function history(SisFixture $s): string
    {
        return hash('sha256', json_encode(array_map($s->sql->rows(...), self::HISTORY), JSON_THROW_ON_ERROR));
    }

    private function rejects(callable $run, string $type): void
    {
        try {
            $run();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error, $error->getMessage());
            return;
        }
        self::fail('Expected ' . $type);
    }
}
