<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class RegistrationSeatCompletionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    public static function changedSources(): iterable
    {
        foreach ([false, true] as $queued) {
            $changes = ['capacity', 'section', 'course', 'enrollment', 'credit', 'fee', 'web', 'genuine_drop'];
            foreach ($changes as $change) {
                yield ($queued ? 'queued ' : 'ordinary ') . $change => [$queued, $change];
            }
        }
    }

    #[DataProvider('changedSources')]
    public function testFinalRegistrationSourceFailureRollsBackEverySideEffect(bool $queued, string $change): void
    {
        $s = new SisFixture();
        $section = $s->section(2, 1250);
        $s->service->register($s->student($s->user())->id, $section->id, true);
        $student = $s->student($s->user());
        if ($queued) {
            $filler = $s->student($s->user());
            $s->service->register($filler->id, $section->id, true);
            $service = $s->waitlists();
            $policy = $service->reviewPolicy(
                $section->id,
                new WaitlistPolicy(true, 50)->describe(),
                0,
                'Fictional waiting-place policy.'
            );
            $service->confirmPolicy(
                $section->id,
                new EntityId($policy['operation_id']),
                $policy['policy'],
                $policy['version'],
                $policy['reason'],
                $policy['review_token']
            );
            $review = $service->review($student->id, $section->id, 'requested', true, null);
            $service->confirm(
                $student->id,
                $section->id,
                new EntityId($review['operation_id']),
                'requested',
                true,
                $review['revision'],
                $review['review_token'],
                $review['reason']
            );
            $s->service->drop($filler->id, $section->id);
        }
        $byStaff = $change !== 'web';
        if (!$byStaff) {
            $s->access->actor = $s->admissions->person($student->personId)->ownerUserId;
            $s->access->staff = false;
        }
        $before = $this->facts($s);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use (
            $s,
            $section,
            $student,
            $change,
            $queued
): void {
            $s->audit->record($actor, $action, $subject);
            if ($action !== ($queued ? 'registration.waitlist_registered' : 'registration.created')) {
                return;
            }
            match ($change) {
                'capacity' => $s->sql->update('sis_sections', ['capacity' => 1], ['id' => $section->id->value]),
                'section' => $s->sql->update('sis_sections', ['active' => 0], ['id' => $section->id->value]),
                'course' => $s->sql->update('sis_courses', ['active' => 0], ['id' => $section->courseId->value]),
                'enrollment' => $s->sql->update('sis_enrollments', ['status' => 'W'],
                    ['student_id' => $student->id->value, 'section_id' => $section->id->value]),
                'credit' => $s->sql->update('sis_academic_credits', ['completed_milli' => 1000],
                    ['student_id' => $student->id->value]),
                'fee' => $s->sql->update('sis_sections', ['fee_minor' => 1750], ['id' => $section->id->value]),
                'web' => $s->sql->update('sis_sections', ['web_registration' => 0], ['id' => $section->id->value]),
                'genuine_drop' => $s->service->drop($student->id, $section->id),
            };
        });
        try {
            $s->courseRegistrationService($audit)->register($student->id, $section->id, $byStaff);
            self::fail('Registration returned success after its accepted source changed.');
        } catch (ConcurrentModificationException | CorruptHistoryException | \DomainException) {
            self::assertSame($before, $this->facts($s));
        }
        $s->service->register($student->id, $section->id, $byStaff);
        self::assertSame(2, $s->registration->sectionCount($section->id));
        if ($queued) {
            self::assertNull($s->waitlists()->view($student->id, $section->id, $byStaff)['rank']);
        }
        $account = $s->sql->one('sis_student_accounts', ['student_id' => $student->id->value]);
        $balance = $s->accounts->get(new \Domain\Finance\ValueObject\AccountId($account['id']))->balance();
        self::assertSame(1250, $balance->minor);
    }

    private function facts(SisFixture $s): array
    {
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_operations', 'sis_history_streams', 'sis_registration_streams',
            'sis_registration_decisions', 'sis_enrollments', 'sis_academic_credits', 'sis_academic_credit_streams',
            'sis_work_pursuit_scopes', 'sis_student_accounts', 'sis_tuition_bills', 'sis_waitlist_state',
            'sis_waitlist_entries', 'sis_registration_updates', 'sis_enrollment_updates', 'sis_sections',
            'sis_courses', 'sis_audit', 'sis_account_entries', 'sis_account_balances',
            'sis_course_drop_receipts'] as $table
        ) {
            $result[$table] = $s->sql->rows($table);
        }
        return $result;
    }
}
