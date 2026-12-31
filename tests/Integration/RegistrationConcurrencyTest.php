<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tests\Support\RegistrationScheduleFixture;
use Tests\Support\WorkflowRecoveryFixture;

final class RegistrationConcurrencyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        require_once dirname(__DIR__) . '/Support/RegistrationScheduleFixture.php';
    }

    public function testTwoConnectionsCompeteForTheLastSeatWithoutOverbooking(): void
    {
        $this->race(false);
    }

    public function testTwoConnectionsRetryTheSameRegistrationWithoutAnotherCharge(): void
    {
        $this->race(true);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testOverlappingSectionsSerializeOnTheSameStudent(bool $commit): void
    {
        $r = new WorkflowRecoveryFixture();
        try {
            $f = $r->sis;
            $student = $f->student();
            $earlier = $f->section(20, 1250);
            $later = $f->section(20, 1800);
            $plans = new RegistrationScheduleFixture($f);
            $plans->publish($earlier, [['2026-09-01T16:00:00Z', '2026-09-01T17:00:00Z']]);
            $plans->publish($later, [['2026-09-01T16:30:00Z', '2026-09-01T17:30:00Z']]);
            $before = $r->facts();
            $first = $r->start('register', [
                'student' => $student->id->value,
                'section' => $earlier->id->value,
            ], 'registration.created');
            $r->send($first, 'go');
            $r->await($first, 'staged');
            $second = $r->start('register', ['student' => $student->id->value, 'section' => $later->id->value]);
            $r->send($second, 'go');
            $r->await($second, 'running');
            $r->awaitLock($second);
            self::assertSame($before, $r->facts());

            if ($commit) {
                $r->send($first, 'continue');
                self::assertSame('accepted', $r->result($first)['state']);
            } else {
                $r->kill($first);
            }
            self::assertSame($commit ? 'rejected' : 'accepted', $r->result($second)['state']);
            $kept = $commit ? $earlier : $later;
            $discarded = $commit ? $later : $earlier;
            self::assertNotNull($f->registration->enrollment($student->id, $kept->id));
            self::assertNull($f->registration->enrollment($student->id, $discarded->id));
            self::assertCount(1, $f->sql->rows('sis_academic_credits'));
            self::assertCount(1, $f->sql->rows('sis_registration_decisions'));
            $accounts = $f->sql->rows('sis_student_accounts');
            self::assertCount(1, $accounts);
            $balance = $f->accounts->get(new AccountId($accounts[0]['id']))->balance()->minor;
            self::assertSame($commit ? 1250 : 1800, $balance);
        } finally {
            $r->close();
        }
    }

    /**
     * Registrations share the term lock: another registration's window check proceeds while one is still open, and
     * publishing a new window waits until it commits. Registrations after the publication use the new window.
     */
    public function testAWindowPublicationWaitsForARegistrationInProgressWhileOtherRegistrationsProceed(): void
    {
        $r = new WorkflowRecoveryFixture();
        try {
            $f = $r->sis;
            if ($f->sql->driver() === 'sqlite') {
                self::markTestSkipped('SQLite serializes writers at the database; run with native qualification.');
            }
            $one = $f->student();
            $two = $f->student();
            $first = $f->section(20, 1250);
            $second = $f->section(20, 1800);
            $windows = $f->windowPolicies();
            $review = $windows->review(
                $f->term,
                new \Domain\Registration\RegistrationWindow(
                    new \Domain\Shared\ValueObject\DateRange(
                        $f->clock->now()->modify('-1 day'),
                        $f->clock->now()->modify('+1 day'),
                    ),
                    4,
                ),
                0,
                'Fictional reviewed registration window.',
            );
            $worker = $r->start('register', [
                'student' => $one->id->value,
                'section' => $first->id->value,
            ], 'registration.created');
            $r->send($worker, 'go');
            $r->await($worker, 'staged');
            $pdo = $f->connection->pdo;
            $pdo->exec($f->sql->driver() === 'pgsql'
                ? "SET lock_timeout = '1s'" : 'SET SESSION innodb_lock_wait_timeout = 1');
            // Another registration's window check shares the term with the one in progress.
            $started = microtime(true);
            $checked = $f->transactions->run(
                static fn () => $windows->checked($f->term, $f->registration->window($f->term)),
            );
            self::assertSame(5, $checked->courseLimit);
            self::assertLessThan(0.9, microtime(true) - $started, 'A registration waited for another one.');
            // Publication needs the term exclusively, so it waits for the registration in progress.
            try {
                $windows->publish($f->term, $review['review_token']);
                self::fail('The window was published while a registration that read it was still open.');
            } catch (\PDOException $error) {
                self::assertTrue(
                    ($error->errorInfo[0] ?? null) === '55P03' || (int) ($error->errorInfo[1] ?? 0) === 1205,
                    'Expected a lock wait timeout.',
                );
            }
            self::assertSame([], $f->sql->rows('sis_reg_windows', ['policy_version' => 1]));
            $r->send($worker, 'continue');
            self::assertSame('accepted', $r->result($worker)['state']);
            $published = $windows->publish($f->term, $review['review_token']);
            $later = $f->service->register($two->id, $second->id, true);
            $history = new \Domain\Registration\ValueObject\EnrollmentHistoryId($later->id->value);
            $stored = iterator_to_array(\EventStoreFixture::framework($f->connection->queryBuilder())
                ->getAggregateHistoryFor($history))[0];
            self::assertSame($published['publication_id'], $stored->metaParam('registration_window')['publication_id']);
            self::assertSame(4, $stored->payload()['eligibility']['course_limit']);
            self::assertCount(2, $f->sql->rows('sis_enrollments'));
        } finally {
            $r->close();
        }
    }

    public function testRecordedStreamPositionCannotBeInsertedTwice(): void
    {
        $r = new WorkflowRecoveryFixture();
        try {
            $f = $r->sis;
            $student = $f->student();
            $section = $f->section(1, 1250);
            $f->service->register($student->id, $section->id, true);
            $before = $r->facts();
            $duplicate = $f->sql->rows('sis_history_events', limit: 1)[0];
            // Distinct row/event identities isolate the stream-position constraint under test.
            $duplicate['id'] = \Domain\Shared\ValueObject\EntityId::generate()->value;
            $duplicate['event_id'] = \Domain\Shared\ValueObject\EntityId::generate()->value;
            try {
                $f->transactions->run(static fn () => $f->sql->insert('sis_history_events', $duplicate));
                self::fail('A duplicate recorded stream position was accepted.');
            } catch (\PDOException $error) {
                self::assertContains((string) $error->getCode(), ['23000', '23505']);
            }
            self::assertSame($before, $r->facts());
        } finally {
            $r->close();
        }
    }

    private function race(bool $sameStudent): void
    {
        $r = new WorkflowRecoveryFixture();
        try {
            $f = $r->sis;
            $one = $f->student();
            $two = $sameStudent ? $one : $f->student();
            $section = $f->section(1, 1250);
            $before = $r->facts();
            $command = ['student' => $one->id->value, 'section' => $section->id->value];
            $first = $r->start('register', $command, 'registration.created');
            $r->send($first, 'go');
            $r->await($first, 'staged');
            self::assertSame($before, $r->facts(), 'Uncommitted registration escaped its transaction.');
            $second = $r->start('register', ['student' => $two->id->value, 'section' => $section->id->value]);
            $r->send($second, 'go');
            $r->await($second, 'running');
            $r->send($first, 'continue');
            $results = [$r->result($first), $r->result($second)];
            $states = array_column($results, 'state');
            sort($states, SORT_STRING);
            self::assertSame($sameStudent ? ['accepted', 'accepted'] : ['accepted', 'rejected'], $states);
            if ($sameStudent) {
                self::assertSame($results[0]['result']['id'], $results[1]['result']['id']);
            }
            self::assertSame(1, $f->registration->sectionCount($section->id));
            foreach (
                ['sis_enrollments', 'sis_academic_credits', 'sis_registration_streams',
                'sis_registration_decisions'] as $table
            ) {
                self::assertCount(1, $f->sql->rows($table));
            }
            self::assertSame(1, $f->sql->rows('sis_registration_decisions')[0]['sequence']);
            $accounts = $f->sql->rows('sis_student_accounts');
            self::assertCount(1, $accounts);
            self::assertSame(1250, $f->accounts->get(new AccountId($accounts[0]['id']))->balance()->minor);
        } finally {
            $r->close();
        }
    }
}
