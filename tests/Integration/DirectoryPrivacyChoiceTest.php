<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Person\DirectoryPrivacy;
use Domain\Person\Service\DirectoryPrivacyLedger;
use Domain\Person\Service\DirectoryPrivacyService;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use Domain\Student\Service\StudentDirectoryPrivacy;
use EventStoreFixture;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class DirectoryPrivacyChoiceTest extends TestCase
{
    private SisFixture $sis;
    private \Domain\Student\Student $student;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    protected function setUp(): void
    {
        $this->sis = new SisFixture();
        $this->student = $this->sis->student();
        $this->sis->access->actor = $this->sis->admissions->person($this->student->personId)->ownerUserId;
    }

    private function ledger(): DirectoryPrivacyLedger
    {
        return new DirectoryPrivacyLedger(EventStoreFixture::history($this->sis->connection->queryBuilder()));
    }

    private function service(?AuditTrail $audit = null): DirectoryPrivacyService
    {
        $s = $this->sis;
        return new DirectoryPrivacyService(
            new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator()),
            $s->admissions,
            new SqlPersonProfileRepository($s->sql),
            new SqlStudentRecordRepository($s->sql),
            $s->profileLedger(),
            $s->restrictionLedger(),
            $this->ledger(),
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock
        );
    }

    private function choice(string $action, ?array $view = null, ?EntityId $operation = null): DirectoryPrivacyChoice
    {
        $view ??= $this->service()->view();
        return new DirectoryPrivacyChoice(
            new EntityId($view['person_id']),
            new EntityId($view['student_id']),
            $operation ?? new EntityId($view['operation_id']),
            $view['identity_version'],
            $view['version'],
            $view['legacy_revision'],
            $action,
            true
        );
    }

    private function staffStatus(): string
    {
        $s = $this->sis;
        return new StudentDirectoryPrivacy(
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            new SqlPersonProfileRepository($s->sql),
            $s->profileLedger(),
            $s->restrictionLedger(),
            $this->ledger(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            $s->finance(),
            $s->officeScope(),
        )->read($this->student->id)['status'];
    }

    public function testExplicitRequestRescissionAndNewRequestRetainFactsWithoutBlockingHolds(): void
    {
        $s = $this->sis;
        $people = $s->sql->rows('sis_persons');
        $events = $s->sql->rows('sis_history_events');
        $view = $this->service()->view();
        self::assertSame('none_recorded', $view['choice']);
        self::assertTrue($view['directory_sharing_restricted']);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $request = $this->choice('requested', $view);
        $receipt = $this->service()->choose($request);
        self::assertSame('requested', $receipt['action']);
        self::assertSame(1, $receipt['version']);
        self::assertSame('restricted', $this->staffStatus());
        $s->sql->update('sis_students', ['active' => 0], ['id' => $this->student->id->value]);
        self::assertSame('restricted', $this->staffStatus());
        $this->service()->choose($this->choice('rescinded'));
        self::assertSame('none_recorded', $this->staffStatus());
        self::assertSame('rescinded', $this->service()->view()['choice']);
        $this->service()->choose($this->choice('requested'));
        self::assertSame('restricted', $this->staffStatus());
        self::assertSame($people, $s->sql->rows('sis_persons'));
        self::assertSame([], $s->sql->rows('sis_restrictions'));
        self::assertCount(count($events) + 3, $s->sql->rows('sis_history_events'));
        self::assertCount(3, $s->sql->rows('sis_history_operations', [], 20));
    }

    public function testTheBusReadsBackAnAcceptedChoiceWithoutRecordingAnything(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $s = $this->sis;
        $service = $this->service();
        $buses = new \ServiceBuses($service);
        $choice = $this->choice('requested');
        $audit = $s->sql->rows('sis_audit', [], 500);
        try {
            $buses->queries()->execute(new \Domain\Person\Query\ChosenDirectoryPrivacyQuery($choice));
            self::fail('An unaccepted choice was read back.');
        } catch (RecordNotFoundException) {
        }
        self::assertSame($audit, $s->sql->rows('sis_audit', [], 500));
        $buses->commands()->execute(new \Domain\Person\Command\ChooseDirectoryPrivacyCommand($choice));
        $events = $s->sql->rows('sis_history_events');
        $audit = $s->sql->rows('sis_audit', [], 500);
        $read = $buses->queries()->execute(new \Domain\Person\Query\ChosenDirectoryPrivacyQuery($choice));
        self::assertSame('requested', $read['action']);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($audit, $s->sql->rows('sis_audit', [], 500));
        self::assertSame($read, $service->choose($choice));
        $changed = new DirectoryPrivacyChoice(
            $choice->person,
            $choice->student,
            $choice->operation,
            $choice->identityVersion,
            $choice->version,
            $choice->legacyRevision,
            'rescinded',
            true,
        );
        $this->expectException(ConcurrentModificationException::class);
        $buses->queries()->execute(new \Domain\Person\Query\ChosenDirectoryPrivacyQuery($changed));
    }

    public function testOriginalAcceptedRetrySurvivesRescissionCalendarAndIdentityChanges(): void
    {
        $s = $this->sis;
        $choice = $this->choice('requested');
        $original = $this->service()->choose($choice);
        $this->service()->choose($this->choice('rescinded'));
        $s->clock->time = $s->clock->now()->modify('+400 days');
        $s->sql->update('sis_person_identifiers', ['version' => 1], ['person_id' => $this->student->personId->value]);
        $before = $s->sql->rows('sis_history_events');
        self::assertSame($original, $this->service()->choose($choice));
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame('rescinded', $this->service()->view()['choice']);
    }

    public function testReceiptLookupSeparatesOnlineChoicesFromCurrentStatusAndOtherOwners(): void
    {
        $s = $this->sis;
        $service = $this->service();
        $request = $this->choice('requested');
        try {
            $service->decisionReceipt($request->operation);
            self::fail('An unaccepted choice cannot be recovered.');
        } catch (RecordNotFoundException) {
            self::assertSame('none_recorded', $service->view()['choice']);
        }
        $first = $service->choose($request);
        $rescind = $this->choice('rescinded');
        $second = $service->choose($rescind);
        $before = EventStoreFixture::historyDigest($s->sql);
        self::assertSame($first, $service->decisionReceipt($request->operation));
        self::assertSame($second, $service->decisionReceipt($rescind->operation));
        self::assertSame('rescinded', $service->view()['choice']);
        self::assertSame($before, EventStoreFixture::historyDigest($s->sql));

        $other = $s->student();
        $s->access->actor = $s->admissions->person($other->personId)->ownerUserId;
        $this->expectException(RecordNotFoundException::class);
        $service->decisionReceipt($request->operation);
    }

    public function testCompetingChoicesAndOperationReuseCannotOverwriteTheAcceptedDecision(): void
    {
        $view = $this->service()->view();
        $first = $this->choice('requested', $view);
        $this->service()->choose($first);
        $before = $this->sis->sql->rows('sis_history_events');
        foreach (
            [$this->choice('requested', $view, EntityId::generate()),
            $this->choice('rescinded', $view, $first->operation)] as $choice
        ) {
            try {
                $this->service()->choose($choice);
                self::fail('A competing choice or reused operation changed privacy.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $this->sis->sql->rows('sis_history_events'));
            }
        }
    }

    public function testRescindingAnOnlineRequestPreservesASeparateLegacyRestriction(): void
    {
        $s = $this->sis;
        $s->restrictions()->create(new Restriction(
            EntityId::generate(),
            $this->student->personId,
            'FERPA',
            0,
            new DateRange(new \DateTimeImmutable('2026-08-01'))
        ), 'Fictional separately received request.');
        $holds = $s->sql->rows('sis_restrictions');
        $this->service()->choose($this->choice('requested'));
        $this->service()->choose($this->choice('rescinded'));
        self::assertSame('restricted', $this->staffStatus());
        self::assertSame('restricted', $this->service()->view()['legacy_status']);
        self::assertSame($holds, $s->sql->rows('sis_restrictions'));
    }

    public function testChangingLegacyDateStatusRequiresFreshConsentWithoutAnotherHoldWrite(): void
    {
        $s = $this->sis;
        $s->restrictions()->create(new Restriction(
            EntityId::generate(),
            $this->student->personId,
            'FERPA',
            0,
            new DateRange(new \DateTimeImmutable('2026-08-11'))
        ), 'Fictional pending restriction.');
        self::assertSame('not_current', $this->service()->view()['legacy_status']);
        $choice = $this->choice('requested');
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertSame('restricted', $this->service()->view()['legacy_status']);
        $this->expectException(ConcurrentModificationException::class);
        $this->service()->choose($choice);
    }

    public function testAChangedLegacySourceRequiresFreshConsent(): void
    {
        $choice = $this->choice('requested');
        $s = $this->sis;
        $s->restrictions()->create(new Restriction(
            EntityId::generate(),
            $this->student->personId,
            'FERPA',
            0,
            new DateRange(new \DateTimeImmutable('2026-08-01'))
        ), 'Fictional intervening registrar record.');
        $before = $s->sql->rows('sis_history_events');
        try {
            $this->service()->choose($choice);
            self::fail('Changed restriction sources accepted stale consent.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
    }

    public function testStaffAuthorityCannotChooseForAnotherStudentOrAdoptAStalePersonContext(): void
    {
        $choice = $this->choice('requested');
        $other = $this->sis->student();
        $this->sis->access->actor = $this->sis->admissions->person($other->personId)->ownerUserId;
        self::assertTrue($this->sis->access->staff);
        $this->expectException(AccessDeniedException::class);
        $this->service()->choose($choice);
    }

    public function testAnAccountWithoutAStudentCannotRecordAnElection(): void
    {
        $this->sis->access->actor = $this->sis->user();
        $this->expectException(AccessDeniedException::class);
        $this->service()->view();
    }

    public static function unavailableActions(): iterable
    {
        yield 'rescission before an actual request' => ['rescinded', false];
        yield 'second request without intervening rescission' => ['requested', true];
    }

    #[DataProvider('unavailableActions')]
    public function testUnavailableTransitionsCannotInventOrReplaceAStudentChoice(string $action, bool $requested): void
    {
        if ($requested) {
            $this->service()->choose($this->choice('requested'));
        }
        $this->expectException(ValidationException::class);
        $this->service()->choose($this->choice($action));
    }

    public static function finalChanges(): iterable
    {
        foreach (['audit', 'actor', 'owner', 'identity', 'date', 'hold'] as $change) {
            foreach ([false, true] as $write) {
                yield $change . ($write ? ' during choice' : ' during owner read') => [$change, $write];
            }
        }
    }

    #[DataProvider('finalChanges')]
    public function testPostAuditMovementRollsBackTheChoiceAndAllNestedFacts(string $change, bool $write): void
    {
        $choice = $this->choice('requested');
        $s = $this->sis;
        $other = $s->user();
        $before = $s->sql->rows('sis_history_events');
        $people = $s->sql->rows('sis_persons');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use (
            $change,
            $s,
            $other,
        ): void {
            $s->audit->record($actor, $action, $subject);
            match ($change) {
                'audit' => throw new \RuntimeException('Fictional required audit failure.'),
                'actor' => $s->access->actor = $other,
                'owner' => $s->sql->update('sis_persons', ['owner_user_id' => $other->value],
                    ['id' => $this->student->personId->value]),
                'identity' => $s->sql->update('sis_person_identifiers', ['version' => 1],
                    ['person_id' => $this->student->personId->value]),
                'date' => $s->clock->time = $s->clock->now()->modify('+1 day'),
                'hold' => $s->restrictions()->create(new Restriction(
                    EntityId::generate(),
                    $this->student->personId,
                    'FERPA',
                    0,
                    new DateRange(new \DateTimeImmutable('2026-08-01'))
                ), 'Fictional actual intervening request.'),
            };
        });
        try {
            if ($write) {
                $this->service($audit)->choose($choice);
            } else {
                $this->service($audit)->view();
            }
            self::fail('A changed source or audit escaped the privacy transaction.');
        } catch (\RuntimeException $error) {
            self::assertTrue($error instanceof AccessDeniedException
                || $error instanceof ConcurrentModificationException
                || $error->getMessage() === 'Fictional required audit failure.');
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertSame($people, $s->sql->rows('sis_persons'));
            self::assertSame([], $s->sql->rows('sis_restrictions'));
        }
    }

    public function testReplayIsBoundedAndDebugSerializationContainsNoStudentChoice(): void
    {
        $this->service()->choose($this->choice('requested'));
        $this->service()->choose($this->choice('rescinded'));
        $root = $this->ledger()->load($this->student->personId, new HistoryReadBudget());
        self::assertSame('{"directory_privacy":"[protected]"}', json_encode($root, JSON_THROW_ON_ERROR));
        $this->expectException(HistoryReadLimitException::class);
        $this->ledger()->load($this->student->personId, new HistoryReadBudget(maximumEvents: 1));
    }

    public function testAnUnconfirmedChoiceIsRefusedWithoutAnyBusinessWrite(): void
    {
        $view = $this->service()->view();
        $this->expectException(ValidationException::class);
        new DirectoryPrivacyChoice(
            new EntityId($view['person_id']),
            new EntityId($view['student_id']),
            EntityId::generate(),
            0,
            0,
            $view['legacy_revision'],
            'requested',
            false
        );
    }

    public function testGenuineNestedRescissionCannotProduceAFalseRequestCompletion(): void
    {
        $choice = $this->choice('requested');
        $before = $this->sis->sql->rows('sis_history_events');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (): void {
            $this->service()->choose($this->choice('rescinded'));
        });
        try {
            $this->service($audit)->choose($choice);
            self::fail('A request completion ignored an actual intervening rescission.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->sis->sql->rows('sis_history_events'));
            self::assertSame('none_recorded', $this->service()->view()['choice']);
        }
    }

    public function testAProtectedEventWithAlteredActorContextCannotRebuildAnElection(): void
    {
        $this->service()->choose($this->choice('requested'));
        $stored = $this->ledger()->load($this->student->personId, new HistoryReadBudget())->last();
        $altered = new \Domain\Shared\EventSourcing\StoredEvent(
            $stored->id,
            $stored->event,
            new \Domain\Shared\EventSourcing\EventContext(
                $this->sis->user(),
                $stored->context->effectiveAt,
                $stored->context->correlation,
                reason: $stored->context->reason
            ),
            $stored->recordedAt,
            $stored->hash
        );
        $root = DirectoryPrivacy::root(new \Domain\Person\ValueObject\DirectoryPrivacyId(
            $this->student->personId->value
        ));
        $this->expectException(CorruptHistoryException::class);
        $root->accept($altered);
    }
}
