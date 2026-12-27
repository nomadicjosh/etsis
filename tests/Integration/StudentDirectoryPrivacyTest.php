<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use Domain\Student\Service\StudentDirectoryPrivacy;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlRestrictionRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class StudentDirectoryPrivacyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function service(
        SisFixture $s,
        ?AuditTrail $audit = null,
        ?StudentAccess $access = null,
    ): StudentDirectoryPrivacy {
        return new StudentDirectoryPrivacy(
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            new SqlPersonProfileRepository($s->sql),
            $s->profileLedger(),
            $s->restrictionLedger(),
            new \Domain\Person\Service\DirectoryPrivacyLedger(
                \EventStoreFixture::history($s->connection->queryBuilder())
            ),
            $access ?? $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $s->finance(),
            $s->officeScope(),
        );
    }

    private function hold(EntityId $person, string $start = '2026-08-01', ?string $end = null): Restriction
    {
        return new Restriction(
            EntityId::generate(),
            $person,
            'FERPA',
            0,
            new DateRange(new DateTimeImmutable($start), $end === null ? null : new DateTimeImmutable($end))
        );
    }

    public function testPlacementNoticeNeedsBothCurrentOfficeScopeAndStudentReadAccess(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $other = $s->legacyPerson($s->user(), 'Fictional', 'Applicant');
        $service = $this->service($s);
        $s->access->actor = $s->user();
        $s->access->staff = false;
        $grants = ['sis:restrictions:manage', 'sis:student:read', 'admin:access:manage'];
        foreach ($grants as $missing) {
            $s->access->grants = array_diff($grants, [$missing]);
            try {
                $service->holdSubject($student->personId);
                self::fail('A duty or office assignment was missing.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $s->access->grants = $grants;
        $notice = $service->holdSubject($student->personId);
        self::assertSame($student->id->value, $notice['student_id']);
        self::assertSame($student->personId->value, $notice['person_id']);
        self::assertSame(['person_id' => $other->id->value, 'student_id' => null], $service->holdSubject($other->id));
        self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
    }

    public function testAdmissionQueueResolvesTheApplicationWithoutDirectorySearchPermission(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $other = $s->legacyPerson($s->user(), 'Fictional', 'Applicant');
        $linked = $s->legacyApplication($student->personId, $s->program, $s->term);
        $unlinked = $s->legacyApplication($other->id, $s->program, $s->term);
        $service = $this->service($s);
        $s->access->actor = $s->user();
        $s->access->staff = false;
        $duties = ['sis:admissions:manage', 'sis:student:read'];
        foreach ($duties as $missing) {
            $s->access->grants = array_diff($duties, [$missing]);
            try {
                $service->application($linked->id);
                self::fail('Application privacy was available without a required duty.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $s->access->grants = $duties;
        $notice = $service->application($linked->id);
        self::assertSame($linked->id->value, $notice['application_id']);
        self::assertSame($student->id->value, $notice['student_id']);
        self::assertSame($student->personId->value, $notice['person_id']);
        self::assertSame(
            ['application_id' => $unlinked->id->value, 'person_id' => $other->id->value, 'student_id' => null],
            $service->application($unlinked->id),
        );
        self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
    }

    public function testAccountNoticeVerifiesFinanceAndStudentAuthorityAndTheExactAccountBinding(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $account = $s->finance()->open($student->id, $s->term, 'USD')->aggregateId();
        $service = $this->service($s);
        $s->access->actor = $s->user();
        $s->access->staff = false;
        $duties = ['sis:finance:read', 'sis:student:read'];
        foreach ($duties as $missing) {
            $s->access->grants = array_diff($duties, [$missing]);
            try {
                $service->account($account);
                self::fail('Account privacy was available without a required duty.');
            } catch (AccessDeniedException) {
                self::assertSame([], $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
            }
        }
        $s->access->grants = $duties;
        try {
            $service->account($account, EntityId::generate());
            self::fail('A different student reference returned account privacy.');
        } catch (AccessDeniedException) {
            self::assertSame([], $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
        }
        $notice = $service->account($account, $student->id);
        self::assertSame((string) $account, $notice['account_id']);
        self::assertSame($student->id->value, $notice['student_id']);
        self::assertArrayNotHasKey('balance_minor', $notice);
        self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
    }

    public function testAdmissionsNoticeRefusesApplicationRelinkDuringAudit(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $s = $workflow->sis;
            $student = $s->student();
            $application = $s->legacyApplication($student->personId, $s->program, $s->term);
            $other = $s->legacyPerson($s->user(), 'Fictional', 'Applicant');
            $audit = $this->createMock(AuditTrail::class);
            $audit->expects(self::once())->method('record')
                ->with($s->access->actor, 'student.directory_privacy_read', $student->id)
                ->willReturnCallback(static function (
                    EntityId $actor,
                    string $action,
                    EntityId $subject,
                ) use (
                    $s,
                    $application,
                    $other,
                ): void {
                    $s->audit->record($actor, $action, $subject);
                    $s->sql->update('sis_applications', ['person_id' => $other->id->value], [
                        'id' => $application->id->value,
                    ]);
                });
            try {
                $this->service($s, $audit)->application($application->id);
                self::fail('A relinked application returned a student privacy notice.');
            } catch (AccessDeniedException) {
                $current = $s->admissions->application($application->id);
                self::assertSame($student->personId->value, $current->personId->value);
                self::assertSame([], $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
            }
        } finally {
            $workflow->close();
        }
    }

    public function testAssistedIntakeRequiresAllDutiesAndResolvesOnlyTheSelectedPerson(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $other = $s->legacyPerson($s->user(), 'Fictional', 'Applicant');
        $service = $this->service($s);
        $s->access->actor = $s->user();
        $s->access->staff = false;
        $duties = ['sis:person:manage', 'sis:admissions:manage', 'sis:student:read'];
        foreach ($duties as $missing) {
            $s->access->grants = array_diff($duties, [$missing]);
            try {
                $service->applicant($student->personId);
                self::fail('Intake privacy was available without a required duty.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $s->access->grants = $duties;
        self::assertSame(
            ['person_id' => $other->id->value, 'student_id' => null],
            $service->applicant($other->id),
        );
        $notice = $service->applicant($student->personId);
        self::assertSame($student->id->value, $notice['student_id']);
        self::assertSame($student->personId->value, $notice['person_id']);
    }

    public function testProfileReviewNoticeNeedsPersonManagementStudentReadAndTheSuperBoundary(): void
    {
        $s = new SisFixture();
        $student = $s->student($s->user());
        $other = $s->legacyPerson($s->user(), 'Fictional', 'Applicant');
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        $people = new \Domain\Person\Service\PersonProfileAccess(
            new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
                $s->sql,
                $s->admissions,
                new \Infrastructure\Identity\RandomInstitutionalIdGenerator(),
            ),
            $s->admissions,
            $roles,
            $s->access,
        );
        $service = $this->service($s);
        $s->access->actor = $s->user();
        $s->access->staff = false;
        $duties = ['sis:person:manage', 'sis:student:read'];
        foreach ($duties as $missing) {
            $s->access->grants = array_diff($duties, [$missing]);
            foreach ([$student->personId, $other->id] as $listed) {
                try {
                    $service->profileReview($listed, $people);
                    self::fail('The worklist notice was available without a required duty.');
                } catch (AccessDeniedException) {
                    self::assertTrue(true);
                }
            }
        }
        self::assertSame([], $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
        $s->access->grants = $duties;
        self::assertSame(
            ['person_id' => $other->id->value, 'student_id' => null],
            $service->profileReview($other->id, $people),
        );
        $notice = $service->profileReview($student->personId, $people);
        self::assertSame([$student->id->value, $student->personId->value], [$notice['student_id'],
            $notice['person_id']]);
        self::assertSame('none_recorded', $notice['status']);
        self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));

        $roles->assign(
            \Domain\Access\Enum\GrantKind::UserRole,
            $s->admissions->person($student->personId)->ownerUserId,
            $roles->roleNamed('super')->id,
            true,
        );
        try {
            $service->profileReview($student->personId, $people);
            self::fail('A super administrator person needs a super administrator reader.');
        } catch (AccessDeniedException) {
            self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
        }
    }

    public function testDefaultDirectoryPrivacyDoesNotFabricateAStudentFerpaRequest(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $before = $s->sql->rows('sis_history_events');
        $result = $this->service($s)->read($student->id);
        self::assertTrue($result['directory_sharing_restricted']);
        self::assertSame('none_recorded', $result['status']);
        self::assertSame($student->id->value, $result['student_id']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertCount(1, $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
    }

    public static function dates(): iterable
    {
        yield 'active indefinite' => ['2026-08-01', null, 'restricted'];
        yield 'active on inclusive final day' => ['2026-08-01', '2026-08-10', 'restricted'];
        yield 'ended' => ['2026-08-01', '2026-08-09', 'not_current'];
        yield 'scheduled' => ['2026-08-11', null, 'not_current'];
    }

    #[DataProvider('dates')]
    public function testRecordedStatusUsesActualDatesAndNeverReturnsPrivateOfficeNotes(
        string $start,
        ?string $end,
        string $status,
    ): void {
        $s = new SisFixture();
        $student = $s->student();
        $hold = $this->hold($student->personId, $start, $end);
        $note = 'Fictional private privacy-office evidence <script>do not disclose</script>.';
        $s->restrictions()->create($hold, $note);
        $before = $s->sql->rows('sis_history_events');
        $result = $this->service($s)->read($student->id);
        self::assertSame($status, $result['status']);
        self::assertSame('2026-08-10', $result['as_of']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame(['student_id', 'name', 'institutional_id', 'status', 'directory_sharing_restricted',
            'as_of', 'timezone'], array_keys($result));
        self::assertStringNotContainsString($note, json_encode($result, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($hold->id->value, json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testPersonWorkspaceNoticeRequiresTheSelectedStudentToBelongToThatPerson(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $privacy = $this->service($s);
        $notice = $privacy->read($student->id, $student->personId);
        self::assertSame($student->personId->value, $notice['person_id']);
        self::assertSame($student->id->value, $notice['student_id']);
        $this->expectException(AccessDeniedException::class);
        $privacy->read($student->id, EntityId::generate());
    }

    public function testARestrictionSurvivesInactiveStudentStatusWithoutChangingRegistrationRules(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $hold = $this->hold($student->personId);
        $s->restrictions()->create($hold, 'Fictional actual directory request.');
        $s->sql->update('sis_students', ['active' => 0], ['id' => $student->id->value]);
        self::assertSame('restricted', $this->service($s)->read($student->id)['status']);
        self::assertFalse($hold->blocksRegistration($s->clock->now(), false));
        self::assertFalse($hold->blocksRegistration($s->clock->now(), true));
    }

    public static function unprotectedDates(): iterable
    {
        yield 'active current row' => [null];
        yield 'ended current row is not proof of a rescission' => ['2026-08-09'];
    }

    #[DataProvider('unprotectedDates')]
    public function testUnprotectedCurrentRowsRequireReviewAndAreNeverConvertedByReading(?string $end): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $hold = $this->hold($student->personId, end: $end);
        new SqlRestrictionRepository($s->sql)->add($hold);
        $before = $s->sql->rows('sis_history_events');
        self::assertSame('needs_review', $this->service($s)->read($student->id)['status']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
    }

    #[DataProvider('unprotectedDates')]
    public function testAnUnrelatedPlacementCannotVerifyEarlierDirectoryRows(?string $end): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $old = $this->hold($student->personId, end: $end);
        new SqlRestrictionRepository($s->sql)->add($old);
        $other = new Restriction(EntityId::generate(), $student->personId, 'NOTICE', 0, $old->dates);
        $s->restrictions()->create($other, 'Fictional independent decision.');
        $before = $s->sql->rows('sis_history_events');
        self::assertSame('needs_review', $this->service($s)->read($student->id)['status']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        $s->restrictions()->create($this->hold($student->personId), 'Fictional separate recorded restriction.');
        $mixed = $s->restrictionLedger()->directorySnapshot(
            $student->personId,
            $s->clock->now(),
            new HistoryReadBudget()
        );
        self::assertTrue($mixed['review_required']);
        self::assertSame('restricted', $this->service($s)->read($student->id)['status']);
    }

    public function testAlteredProtectedRestrictionRoutingCannotReturnASuccessfulStatus(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $hold = $this->hold($student->personId);
        $s->restrictions()->create($hold, 'Fictional actual directory request.');
        $s->sql->update('sis_restrictions', ['code' => 'OTHER'], ['id' => $hold->id->value]);
        $this->expectException(CorruptHistoryException::class);
        $this->service($s)->read($student->id);
    }

    public function testSourceMovementDuringRequiredReadAuditRefusesFalseAbsenceAndRollsBackNestedWrites(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $before = $s->sql->rows('sis_history_events');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (
            EntityId $actor,
            string $action,
            EntityId $id,
        ) use (
            $s,
            $student,
        ): void {
            $s->audit->record($actor, $action, $id);
            $s->restrictions()->create($this->hold($student->personId), 'Fictional intervening request.');
        });
        try {
            $this->service($s, $audit)->read($student->id);
            self::fail('A stale absence escaped the required audit.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertSame([], $s->sql->rows('sis_restrictions'));
        }
    }

    public function testDeniedAuthorityAndAuditFailureCannotReturnPrivateStatus(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional required audit failure.'));
        $before = $s->sql->rows('sis_audit');
        try {
            $this->service($s, $audit)->read($student->id);
            self::fail('A failed access audit returned private status.');
        } catch (\RuntimeException $error) {
            self::assertSame('Fictional required audit failure.', $error->getMessage());
            self::assertSame($before, $s->sql->rows('sis_audit'));
        }
        $s->access->staff = false;
        $this->expectException(AccessDeniedException::class);
        $this->service($s)->read($student->id);
    }

    public static function finalChanges(): iterable
    {
        yield 'student-read authority revoked' => ['authority'];
        yield 'calendar boundary crossed' => ['date'];
        yield 'canonical account link changed' => ['owner'];
    }

    #[DataProvider('finalChanges')]
    public function testFinalAuthorityCalendarAndIdentityChangesCannotEscapeTheAudit(string $change): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $other = $s->user();
        $before = $s->sql->rows('sis_persons');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $id,
        ) use (
            $s,
            $student,
            $other,
            $change,
        ): void {
            $s->audit->record($actor, $action, $id);
            if ($change === 'authority') {
                $s->access->staff = false;
            } elseif ($change === 'date') {
                $s->clock->time = $s->clock->now()->modify('+1 day');
            } else {
                $s->sql->update('sis_persons', ['owner_user_id' => $other->value], ['id' => $student->personId->value]);
            }
        });
        try {
            $this->service($s, $audit)->read($student->id);
            self::fail('An outdated private status escaped the final source checks.');
        } catch (AccessDeniedException | ConcurrentModificationException) {
            self::assertSame($before, $s->sql->rows('sis_persons'));
            self::assertSame([], $s->sql->rows('sis_audit', ['action' => 'student.directory_privacy_read']));
        }
    }

    public function testAuthorityIsCheckedAgainAfterFinalReplayBeforeReturningPrivateStatus(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $calls = 0;
        $access = $this->createStub(StudentAccess::class);
        $check = static function (string $permission) use ($s, &$calls): EntityId {
            $actor = $s->access->requirePermission($permission);
            if (++$calls === 2) {
                $s->access->staff = false;
            }
            return $actor;
        };
        $access->method('requirePermission')->willReturnCallback($check);
        $access->method('authenticatedUserId')->willReturnCallback($s->access->authenticatedUserId(...));
        $access->method('requireOwnerOrPermission')->willReturnCallback($s->access->requireOwnerOrPermission(...));
        $this->expectException(AccessDeniedException::class);
        $this->service($s, access: $access)->read($student->id);
    }

    public function testRepeatedSourceVerificationSharesItsFiniteReplayBudget(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $s->restrictions()->create($this->hold($student->personId), 'Fictional actual directory request.');
        $budget = new HistoryReadBudget(maximumEvents: 3);
        $s->restrictionLedger()->directorySnapshot($student->personId, $s->clock->now(), $budget);
        $this->expectException(HistoryReadLimitException::class);
        $s->restrictionLedger()->directorySnapshot($student->personId, $s->clock->now(), $budget);
    }
}
