<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Audit\Repository\AuditTrail;
use Domain\HumanResources\JobDefinition;
use Domain\Scheduling\TimeSlot;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeSubmissionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    public function testRetryReturnsOriginalSubmissionWithoutRepeatingTheEntryOrAudit(): void
    {
        $s = new \SisFixture();
        $service = $s->timesheetService();
        $employee = $service->addEmployee($s->student()->personId, 'Fictional employee');
        $work = new TimeSlot(
            new DateTimeImmutable('2026-08-11T09:00:00-07:00'),
            new DateTimeImmutable('2026-08-11T10:00:00-07:00')
        );
        $operation = EntityId::generate();
        $original = $service->submit($employee, $work, $operation);
        $tables = ['sis_timesheets', 'sis_timesheet_positions', 'sis_audit', 'sis_history_events'];
        $before = array_map($s->sql->rows(...), $tables);
        self::assertEquals($original, $service->submit($employee, $work, $operation));
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
        self::assertSame($operation->value, $original->id->value);
        $ciphertext = $s->sql->rows('sis_timesheets')[0]['encrypted_submission'];
        self::assertStringNotContainsString($employee->value, $ciphertext);
        self::assertStringNotContainsString('2026-08-11', $ciphertext);
    }

    private function work(int $hour = 9): TimeSlot
    {
        return new TimeSlot(
            new DateTimeImmutable(sprintf('2026-08-11T%02d:00:00-07:00', $hour)),
            new DateTimeImmutable(sprintf('2026-08-11T%02d:00:00-07:00', $hour + 1))
        );
    }

    private function setupWork(): array
    {
        $s = new \SisFixture();
        $service = $s->timesheetService();
        $owner = $s->access->actor;
        $employee = $service->addEmployee($s->student()->personId, 'Fictional employee');
        return [$s, $service, $employee, $owner];
    }

    public function testOriginalOwnerRetrySurvivesActualApprovalAndEmploymentDeactivation(): void
    {
        [$s, $service, $employee, $owner] = $this->setupWork();
        $operation = EntityId::generate();
        $original = $service->submit($employee, $this->work(), $operation);
        $s->access->actor = $s->user();
        $service->decide($operation, true, 0);
        $detail = $service->employeeDetails($employee);
        $service->editEmployee(
            $employee,
            'Fictional ended employment',
            false,
            $detail['revision'],
            'Record fictional deactivation after genuine time approval.'
        );
        $s->access->actor = $owner;
        $s->access->staff = false;
        $before = $s->sql->rows('sis_history_events');
        self::assertEquals($original, $service->submit($employee, $this->work(), $operation));
        self::assertSame('approved', $service->entryDetails($operation)['status']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        $this->expectException(\DomainException::class);
        $service->submit($employee, $this->work(12), EntityId::generate());
    }

    public function testRejectionDoesNotReleaseTheOriginalOperationForADifferentSubmission(): void
    {
        [$s, $service, $employee, $owner] = $this->setupWork();
        $operation = EntityId::generate();
        $original = $service->submit($employee, $this->work(), $operation);
        $s->access->actor = $s->user();
        $service->decide($operation, false, 0);
        $s->access->actor = $owner;
        self::assertEquals($original, $service->submit($employee, $this->work(), $operation));
        $new = $service->submit($employee, $this->work(), EntityId::generate());
        self::assertNotSame($original->id->value, $new->id->value);
        self::assertSame('rejected', $service->entryDetails($operation)['status']);
        $this->expectException(ConcurrentModificationException::class);
        $service->submit($employee, $this->work(12), $operation);
    }

    public function testAnotherAuthorizedActorCannotClaimTheOriginalSubmission(): void
    {
        [$s, $service, $employee] = $this->setupWork();
        $operation = EntityId::generate();
        $service->submit($employee, $this->work(), $operation);
        $s->access->actor = $s->user();
        $this->expectException(ConcurrentModificationException::class);
        $service->submit($employee, $this->work(), $operation);
    }

    public function testOriginalSelectedPositionAndRequestSurviveARealAssignmentChange(): void
    {
        [$s, $service, $employee] = $this->setupWork();
        $job = new JobDefinition(
            EntityId::generate(),
            'FICT',
            'Fictional worked position',
            'USD',
            'hourly',
            true,
            rateMinor: 2500
        );
        $s->hrLibrary()->save($job, null);
        $position = EntityId::generate();
        $s->positions()->assign(
            $employee,
            $position,
            $job->id,
            0,
            null,
            '2026-01-01',
            null,
            2500,
            1000,
            'Fictional original appointment.'
        );
        $operation = EntityId::generate();
        $original = $service->submit($employee, $this->work(), $operation, $position, 1);
        $s->positions()->end($employee, $position, 1, '2026-08-10', 'Fictional later corrected assignment end.');
        $before = $s->sql->rows('sis_timesheet_positions');
        self::assertEquals($original, $service->submit($employee, $this->work(), $operation, $position, 1));
        self::assertSame($before, $s->sql->rows('sis_timesheet_positions'));
        $this->expectException(ConcurrentModificationException::class);
        $service->submit($employee, $this->work(), $operation);
    }

    public function testFormerOwnerCannotReadAReceiptThroughSubmissionRetry(): void
    {
        [$s, $service, $employee] = $this->setupWork();
        $operation = EntityId::generate();
        $service->submit($employee, $this->work(), $operation);
        $s->access->actor = $s->user();
        $s->access->staff = false;
        $this->expectException(AccessDeniedException::class);
        $service->submit($employee, $this->work(), $operation);
    }

    public function testExistingUnrecordedSubmissionDoesNotAcquireAnInventedReceipt(): void
    {
        [$s, $service, $employee] = $this->setupWork();
        $operation = EntityId::generate();
        $service->submit($employee, $this->work(), $operation);
        $s->sql->update('sis_timesheets', ['encrypted_submission' => null], ['id' => $operation->value]);
        $before = $s->sql->rows('sis_timesheets');
        try {
            $service->submit($employee, $this->work(), $operation);
            self::fail('An unknown earlier submission must not gain a receipt.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $s->sql->rows('sis_timesheets'));
        }
    }

    public function testDamagedOrSwappedReceiptsCannotReturnAnotherOriginal(): void
    {
        [$s, $service, $employee] = $this->setupWork();
        $a = $service->submit($employee, $this->work(), EntityId::generate());
        $b = $service->submit($employee, $this->work(12), EntityId::generate());
        $sealed = $s->sql->one('sis_timesheets', ['id' => $b->id->value])['encrypted_submission'];
        foreach (['fictional damaged ciphertext', $sealed] as $invalid) {
            $s->sql->update('sis_timesheets', ['encrypted_submission' => $invalid], ['id' => $a->id->value]);
            try {
                $service->submit($employee, $this->work(), $a->id);
                self::fail('Invalid submission evidence must fail closed.');
            } catch (CorruptHistoryException) {
                self::assertCount(2, $s->sql->rows('sis_timesheets'));
            }
        }
    }

    public static function completionChanges(): array
    {
        return ['audit failure' => ['audit'], 'deactivation' => ['inactive'], 'receipt loss' => ['receipt'],
            'ownership change' => ['owner'], 'unrecorded decision' => ['status'], 'new appointment' => ['position']];
    }

    #[DataProvider('completionChanges')]
    public function testChangedCompletionRollsBackTheSubmissionReceiptAndRequiredAudit(string $change): void
    {
        [$s, , $employee] = $this->setupWork();
        $operation = EntityId::generate();
        $person = $s->timesheetService()->employeeProfile($employee)->person;
        $replacement = $s->user();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use (
            $s,
            $operation,
            $employee,
            $person,
            $replacement,
            $change
): void {
            if ($change === 'audit') {
                throw new \RuntimeException('Fictional unavailable audit.');
            } elseif ($change === 'inactive') {
                $detail = $s->timesheetService()->employeeDetails($employee);
                $s->timesheetService()->editEmployee(
                    $employee,
                    $detail['job_title'],
                    false,
                    $detail['revision'],
                    'Fictional concurrent employment change.'
                );
            } elseif ($change === 'owner') {
                $s->sql->update('sis_persons', ['owner_user_id' => $replacement->value], ['id' => $person->id->value]);
                $s->access->staff = false;
            } elseif ($change === 'status') {
                $s->sql->update('sis_timesheets', ['status' => 'approved', 'version' => 1,
                    'approved_by' => $replacement->value], ['id' => $operation->value]);
            } elseif ($change === 'position') {
                $job = new JobDefinition(
                    EntityId::generate(),
                    'FICT',
                    'Fictional new assignment',
                    'USD',
                    'hourly',
                    true,
                    rateMinor: 2500
                );
                $s->hrLibrary()->save($job, null);
                $s->positions()->assign(
                    $employee,
                    EntityId::generate(),
                    $job->id,
                    0,
                    null,
                    '2026-01-01',
                    null,
                    2500,
                    1000,
                    'Fictional appointment accepted during submission audit.'
                );
            } else {
                $s->sql->update('sis_timesheets', ['encrypted_submission' => null], ['id' => $operation->value]);
            }
        });
        $tables = ['sis_timesheets', 'sis_timesheet_positions', 'sis_audit', 'sis_history_events', 'sis_employees',
            'sis_employee_positions'];
        $before = array_map($s->sql->rows(...), $tables);
        try {
            $s->timesheetService($audit)->submit($employee, $this->work(), $operation);
            self::fail('Changed submission completion must roll back.');
        } catch (\RuntimeException | \DomainException $failure) {
            self::assertNotSame('Changed submission completion must roll back.', $failure->getMessage());
            self::assertSame($before, array_map($s->sql->rows(...), $tables));
        }
    }

    public function testSubsecondWorkCannotLosePrecisionInTheOriginalReceipt(): void
    {
        [$s, $service, $employee] = $this->setupWork();
        $this->expectException(ValidationException::class);
        $service->submit($employee, new TimeSlot(
            new DateTimeImmutable('2026-08-11T09:00:00.5Z'),
            new DateTimeImmutable('2026-08-11T10:00:00Z')
        ), EntityId::generate());
    }
}
