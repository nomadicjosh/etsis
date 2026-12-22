<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\DirectoryPrivacyFixture;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class ReceivedDirectoryPrivacyTest extends TestCase
{
    private SisFixture $sis;
    private \Domain\Student\Student $student;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/DirectoryPrivacyFixture.php';
    }

    protected function setUp(): void
    {
        $this->sis = new SisFixture();
        $this->student = $this->sis->student();
        $this->sis->access->actor = $this->sis->admissions->person($this->student->personId)->ownerUserId;
    }

    private function fields(string $action = 'requested', ?array $context = null): array
    {
        $context ??= DirectoryPrivacyFixture::staff($this->sis)->context($this->student->id);
        return array_intersect_key($context, array_flip([
            'person_id', 'student_id', 'identity_version', 'operation_id', 'version', 'revision',
        ])) + ['action' => $action, 'received_on' => $action === 'voided' ? null : '2026-08-09',
            'target_operation_id' => $action === 'voided' ? $context['external']['operation_id'] : null,
            'method' => 'paper', 'evidence_reference' => 'FICTIONAL-PRIVATE-CASE-42 <script>',
            'policy_reference' => 'Fictional handbook edition 2026 §8',
            'reason' => "Fictional verified student request.\nEvidence retained in institutional custody.",
            'verified' => true];
    }

    private function record(string $action): array
    {
        $service = DirectoryPrivacyFixture::staff($this->sis);
        $command = ReceivedDirectoryPrivacyRequest::from($this->fields($action));
        $review = $service->review($this->student->id, $command);
        return $service->confirm($this->student->id, $command, $review['review_token']);
    }

    private function online(string $action): array
    {
        $service = DirectoryPrivacyFixture::owner($this->sis);
        $view = $service->view();
        return $service->choose(new DirectoryPrivacyChoice(
            new EntityId($view['person_id']),
            new EntityId($view['student_id']),
            new EntityId($view['operation_id']),
            $view['identity_version'],
            $view['version'],
            $view['legacy_revision'],
            $action,
            true
        ));
    }

    public function testReceivedRequestRescissionAndReasonedVoidsRetainEveryFactInTheSameJournal(): void
    {
        $s = $this->sis;
        $before = $s->sql->rows('sis_history_events');
        $people = $s->sql->rows('sis_persons');
        $request = $this->record('requested');
        $service = DirectoryPrivacyFixture::staff($s);
        $context = $service->context($this->student->id);
        self::assertSame('requested', $context['external']['action']);
        self::assertSame('2026-08-09', $context['external']['received_on']);
        self::assertSame($s->clock->now()->format(DATE_ATOM), $request['effective_at']);
        self::assertSame('FICTIONAL-PRIVATE-CASE-42 <script>', $context['external']['evidence_reference']);
        self::assertSame('requested', DirectoryPrivacyFixture::owner($s)->view()['external_status']);
        $this->record('rescinded');
        self::assertSame('rescinded', DirectoryPrivacyFixture::owner($s)->view()['external_status']);
        $this->record('voided');
        self::assertSame('requested', DirectoryPrivacyFixture::owner($s)->view()['external_status']);
        $this->record('voided');
        self::assertSame('none_recorded', DirectoryPrivacyFixture::owner($s)->view()['external_status']);
        $this->record('requested');
        self::assertCount(count($before) + 5, $s->sql->rows('sis_history_events'));
        self::assertSame($people, $s->sql->rows('sis_persons'));
        self::assertSame([], $s->sql->rows('sis_restrictions'));
        self::assertStringNotContainsString('FICTIONAL-PRIVATE-CASE-42', json_encode(
            $s->sql->rows('sis_history_events'),
            JSON_THROW_ON_ERROR
        ));
    }

    public function testVerifiedLegacyRequestRetainsTheExactSourceAndCannotUseAnUnrelatedReference(): void
    {
        $s = $this->sis;
        $source = EntityId::generate();
        $s->restrictions()->create(new Restriction(
            $source,
            $this->student->personId,
            'FERPA',
            0,
            new DateRange(new \DateTimeImmutable('2026-08-01'))
        ), 'Fictional legacy record.');
        $holds = $s->sql->rows('sis_restrictions');
        $service = DirectoryPrivacyFixture::staff($s);
        $fields = $this->fields();
        self::assertSame([$source->value], $service->context($this->student->id)['legacy_restriction_ids']);
        try {
            $service->review($this->student->id, ReceivedDirectoryPrivacyRequest::from(
                $fields + ['legacy_restriction_id' => EntityId::generate()->value]
            ));
            self::fail('An unrelated reference passed review.');
        } catch (ValidationException) {
            self::assertNull($service->context($this->student->id)['external']);
        }
        $command = ReceivedDirectoryPrivacyRequest::from($fields + ['legacy_restriction_id' => $source->value]);
        $review = $service->review($this->student->id, $command);
        self::assertSame($source->value, $review['command']['legacy_restriction_id']);
        $receipt = $service->confirm($this->student->id, $command, $review['review_token']);
        self::assertSame($receipt, $service->confirm($this->student->id, $command, $review['review_token']));
        self::assertSame($source->value, $receipt['legacy_restriction_id']);
        self::assertSame($source->value, $service->context($this->student->id)['external']['legacy_restriction_id']);
        $hold = ReceivedDirectoryPrivacyRequest::from(array_replace($this->fields(), [
            'action' => 'hold_verified',
            'legacy_restriction_id' => $source->value,
            'legacy_restriction_revision' => $service->context($this->student->id)['legacy_restriction_revisions'][$source->value],
            'reason' => 'Fictional archived hold order verifies the original decision.',
        ]));
        try {
            $service->review($this->student->id, ReceivedDirectoryPrivacyRequest::from(array_replace($hold->fields(), [
                'legacy_restriction_revision' => str_repeat('0', 64),
            ])));
            self::fail('A different hold revision passed review.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $service->context($this->student->id)['reviewed_legacy_holds']);
        }
        $holdReview = $service->review($this->student->id, $hold);
        $holdReceipt = $service->confirm($this->student->id, $hold, $holdReview['review_token']);
        $context = $service->context($this->student->id);
        self::assertSame('hold_verified', $holdReceipt['action']);
        self::assertSame([$source->value => '2026-08-09'], $context['reviewed_legacy_holds']);
        self::assertSame('requested', $context['external']['action']);
        $original = $service->decisionReceipt($this->student->id, $hold->operation);
        $voidFields = array_replace($this->fields(), [
            'action' => 'hold_voided',
            'received_on' => null,
            'legacy_restriction_id' => $source->value,
            'legacy_restriction_revision' => $context['legacy_restriction_revisions'][$source->value],
            'reason' => 'Fictional evidence was later found to describe a different decision.',
        ]);
        try {
            $service->review($this->student->id, ReceivedDirectoryPrivacyRequest::from(
                $voidFields
            ));
            self::fail('A void passed without the original hold decision reference.');
        } catch (ValidationException) {
            self::assertSame([$source->value => '2026-08-09'], $service->context($this->student->id)['reviewed_legacy_holds']);
        }
        $void = ReceivedDirectoryPrivacyRequest::from(array_replace($voidFields, [
            'target_operation_id' => $hold->operation->value,
        ]));
        $voidReview = $service->review($this->student->id, $void);
        $voidReceipt = $service->confirm($this->student->id, $void, $voidReview['review_token']);
        self::assertSame('hold_voided', $voidReceipt['action']);
        self::assertSame([], $service->context($this->student->id)['reviewed_legacy_holds']);
        self::assertSame($original, $service->decisionReceipt($this->student->id, $hold->operation));
        self::assertSame($holds, $s->sql->rows('sis_restrictions'));
    }

    public function testOnlineAndReceivedChoicesRemainIndependentAcrossInterleavedRequestsAndRescissions(): void
    {
        $s = $this->sis;
        $this->record('requested');
        $this->online('requested');
        $this->record('rescinded');
        $view = DirectoryPrivacyFixture::owner($s)->view();
        self::assertSame('requested', $view['choice']);
        self::assertSame('rescinded', $view['external_status']);
        $this->online('rescinded');
        $this->record('voided');
        $view = DirectoryPrivacyFixture::owner($s)->view();
        self::assertSame('rescinded', $view['choice']);
        self::assertSame('requested', $view['external_status']);
        self::assertStringNotContainsString('evidence_reference', json_encode($view, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('policy_reference', json_encode($view, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('Fictional verified', json_encode($view, JSON_THROW_ON_ERROR));
    }

    public function testTheBusReadsBackARecordedRequestWithoutRecordingAnything(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $s = $this->sis;
        $service = DirectoryPrivacyFixture::staff($s);
        $buses = new \ServiceBuses($service);
        $command = ReceivedDirectoryPrivacyRequest::from($this->fields());
        $review = $service->review($this->student->id, $command);
        $read = fn (ReceivedDirectoryPrivacyRequest $request): array => $buses->queries()->execute(
            new \Domain\Person\Query\RecordedReceivedDirectoryPrivacyQuery(
                $this->student->id,
                $request,
                $review['review_token'],
            ),
        );
        $audit = $s->sql->rows('sis_audit', [], 500);
        try {
            $read($command);
            self::fail('An unrecorded request was read back.');
        } catch (RecordNotFoundException) {
        }
        self::assertSame($audit, $s->sql->rows('sis_audit', [], 500));
        $buses->commands()->execute(new \Domain\Person\Command\RecordReceivedDirectoryPrivacyCommand(
            $this->student->id,
            $command,
            $review['review_token'],
        ));
        $events = $s->sql->rows('sis_history_events');
        $audit = $s->sql->rows('sis_audit', [], 500);
        $receipt = $read($command);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($audit, $s->sql->rows('sis_audit', [], 500));
        self::assertSame($receipt, $service->confirm($this->student->id, $command, $review['review_token']));
        self::assertStringNotContainsString('Fictional verified', json_encode($receipt, JSON_THROW_ON_ERROR));
        $this->expectException(ConcurrentModificationException::class);
        $changed = ['reason' => 'A different fictional reason.'] + $command->fields();
        $read(ReceivedDirectoryPrivacyRequest::from($changed));
    }

    public function testOriginalAcceptedStaffRetrySurvivesExpiryLaterRescissionAndVoidWithoutReapplyingIt(): void
    {
        $service = DirectoryPrivacyFixture::staff($this->sis);
        $command = ReceivedDirectoryPrivacyRequest::from($this->fields());
        $review = $service->review($this->student->id, $command);
        $receipt = $service->confirm($this->student->id, $command, $review['review_token']);
        $this->record('rescinded');
        $this->record('voided');
        $this->record('voided');
        $this->sis->clock->time = $this->sis->clock->now()->modify('+400 days');
        $before = $this->sis->sql->rows('sis_history_events');
        self::assertSame($receipt, $service->confirm($this->student->id, $command, $review['review_token']));
        self::assertSame($before, $this->sis->sql->rows('sis_history_events'));
        self::assertSame('none_recorded', DirectoryPrivacyFixture::owner($this->sis)->view()['external_status']);
    }

    public function testLegacyHoldReceiptAndRetryVerifyProtectedEvidenceAfterTheirAudit(): void
    {
        $s = $this->sis;
        $student = $this->student->id;
        $hold = EntityId::generate();
        $s->restrictions()->create(new Restriction(
            $hold,
            $this->student->personId,
            'FERPA',
            0,
            new DateRange(new \DateTimeImmutable('2026-08-01')),
        ), 'Fictional legacy hold.');
        $service = DirectoryPrivacyFixture::staff($s);
        $context = $service->context($student);
        $command = ReceivedDirectoryPrivacyRequest::from(array_replace($this->fields(context: $context), [
            'action' => 'hold_verified',
            'legacy_restriction_id' => $hold->value,
            'legacy_restriction_revision' => $context['legacy_restriction_revisions'][$hold->value],
        ]));
        $review = $service->review($student, $command);
        $saved = $service->confirm($student, $command, $review['review_token']);
        $reference = $service->decisionReceipt($student, $command->operation);
        $facts = \EventStoreFixture::historyDigest($s->sql);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::exactly(2))->method('record')
            ->with($s->access->actor, 'student.directory_received_receipt_read', $student)
            ->willReturnCallback(static function () use ($s, $command): void {
                $s->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid legacy hold receipt'],
                    ['id' => $command->operation->value],
                );
            });
        $checked = DirectoryPrivacyFixture::staff($s, $audit);
        foreach ([
            fn () => $checked->decisionReceipt($student, $command->operation),
            fn () => $checked->confirm($student, $command, $review['review_token']),
        ] as $read) {
            try {
                $read();
                self::fail('A damaged legacy hold decision was returned after the required audit.');
            } catch (CorruptHistoryException) {
                self::assertSame($facts, \EventStoreFixture::historyDigest($s->sql));
            }
        }
        self::assertSame($reference, $service->decisionReceipt($student, $command->operation));
        self::assertSame($saved, $service->confirm($student, $command, $review['review_token']));
    }

    public function testReceiptLookupReturnsOnlyTheSubmittingRegistrarsReceivedDecision(): void
    {
        $s = $this->sis;
        $student = $this->student->id;
        $service = DirectoryPrivacyFixture::staff($s);
        $preview = $service->context($student);
        $online = $this->online('requested');
        foreach ([$preview['operation_id'], $online['operation_id']] as $unknown) {
            try {
                $service->decisionReceipt($student, new EntityId($unknown));
                self::fail('Only an accepted registrar decision can be retrieved.');
            } catch (RecordNotFoundException) {
                self::assertNull($service->context($student)['external']);
            }
        }
        $first = $this->record('requested');
        $second = $this->record('rescinded');
        $void = $this->record('voided');
        $before = \EventStoreFixture::historyDigest($s->sql);
        foreach ([$first, $second, $void] as $decision) {
            $saved = $service->decisionReceipt($student, new EntityId($decision['operation_id']));
            self::assertSame($decision + [
                'received_on' => $decision['action'] === 'voided' ? null : '2026-08-09',
                'method' => 'paper',
            ], $saved);
        }
        self::assertSame($first['operation_id'], $service->context($student)['external']['operation_id']);
        self::assertSame($before, \EventStoreFixture::historyDigest($s->sql));
        $s->access->actor = $s->admissions->person($s->student()->personId)->ownerUserId;
        $this->expectException(RecordNotFoundException::class);
        $service->decisionReceipt($student, new EntityId($void['operation_id']));
    }

    public static function invalidRecords(): iterable
    {
        yield 'no actual verification' => ['verified', false, 'requested'];
        yield 'missing evidence' => ['evidence_reference', '', 'requested'];
        yield 'missing institutional policy' => ['policy_reference', '', 'requested'];
        yield 'missing reason' => ['reason', '', 'requested'];
        yield 'future receipt' => ['received_on', '2026-08-11', 'requested'];
        yield 'rescission before a received request' => ['action', 'rescinded', 'requested'];
        yield 'void needs a real target' => ['action', 'voided', 'requested'];
        yield 'receipt predates the request being rescinded' => ['received_on', '2026-08-08', 'rescinded'];
    }

    #[DataProvider('invalidRecords')]
    public function testInvalidEvidenceDatesAndTransitionsCannotRecordARequest(
        string $field,
        mixed $value,
        string $action,
    ): void {
        if ($action === 'rescinded') {
            $this->record('requested');
        }
        $fields = $this->fields($action);
        $fields[$field] = $value;
        $before = $this->sis->sql->rows('sis_history_events');
        try {
            DirectoryPrivacyFixture::staff($this->sis)->review(
                $this->student->id,
                ReceivedDirectoryPrivacyRequest::from($fields)
            );
            self::fail('Invalid request evidence created a review.');
        } catch (ValidationException) {
            self::assertSame($before, $this->sis->sql->rows('sis_history_events'));
        }
    }

    public function testChangedInputStaleSourceAndExpiredReviewCannotConfirmFreshHistory(): void
    {
        $service = DirectoryPrivacyFixture::staff($this->sis);
        $fields = $this->fields();
        $command = ReceivedDirectoryPrivacyRequest::from($fields);
        $review = $service->review($this->student->id, $command);
        $fields['reason'] = 'A different fictional reason.';
        try {
            $service->confirm(
                $this->student->id,
                ReceivedDirectoryPrivacyRequest::from($fields),
                $review['review_token']
            );
            self::fail('Changed review input passed the proof.');
        } catch (ValidationException) {
            self::assertSame('none_recorded', DirectoryPrivacyFixture::owner($this->sis)->view()['external_status']);
        }
        $this->sis->clock->time = $this->sis->clock->now()->modify('+1200 seconds');
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm($this->student->id, $command, $review['review_token']);
    }

    public static function independentDuties(): iterable
    {
        yield 'student read' => ['sis:student:read'];
        yield 'canonical person management' => ['sis:person:manage'];
    }

    #[DataProvider('independentDuties')]
    public function testBothCurrentDutiesAreRequiredEvenForTheStudentOwner(string $denied): void
    {
        $s = $this->sis;
        $access = $this->createStub(\Domain\Shared\Security\StudentAccess::class);
        $access->method('authenticatedUserId')->willReturnCallback($s->access->authenticatedUserId(...));
        $check = static function (string $permission) use ($s, $denied): EntityId {
            if ($permission === $denied) {
                throw new AccessDeniedException();
            }
            return $s->access->requirePermission($permission);
        };
        $access->method('requirePermission')->willReturnCallback($check);
        $this->expectException(AccessDeniedException::class);
        DirectoryPrivacyFixture::staff($s, access: $access)->context($this->student->id);
    }

    public function testTheReviewBelongsToItsActualStaffActor(): void
    {
        $service = DirectoryPrivacyFixture::staff($this->sis);
        $command = ReceivedDirectoryPrivacyRequest::from($this->fields());
        $review = $service->review($this->student->id, $command);
        $this->sis->access->actor = $this->sis->user();
        $before = $this->sis->sql->rows('sis_history_events');
        try {
            $service->confirm($this->student->id, $command, $review['review_token']);
            self::fail('Another staff actor consumed the original review.');
        } catch (ValidationException) {
            self::assertSame($before, $this->sis->sql->rows('sis_history_events'));
        }
    }

    public function testInactiveStudentAndEarlierOnlineReceiptsSurviveReceivedDecisionsUnchanged(): void
    {
        $s = $this->sis;
        $owner = DirectoryPrivacyFixture::owner($s);
        $view = $owner->view();
        $command = new DirectoryPrivacyChoice(
            new EntityId($view['person_id']),
            new EntityId($view['student_id']),
            new EntityId($view['operation_id']),
            $view['identity_version'],
            $view['version'],
            $view['legacy_revision'],
            'requested',
            true
        );
        $receipt = $owner->choose($command);
        $before = $s->sql->rows('sis_history_events');
        $s->sql->update('sis_students', ['active' => 0], ['id' => $this->student->id->value]);
        $this->record('requested');
        $this->record('rescinded');
        self::assertSame($receipt, $owner->choose($command));
        foreach ($before as $row) {
            self::assertSame($row, $s->sql->one('sis_history_events', ['id' => $row['id']]));
        }
        self::assertSame('requested', $owner->view()['choice']);
        self::assertSame('rescinded', $owner->view()['external_status']);
    }

    public function testAnInterveningOnlineChoiceInvalidatesAReceivedReview(): void
    {
        $service = DirectoryPrivacyFixture::staff($this->sis);
        $command = ReceivedDirectoryPrivacyRequest::from($this->fields());
        $review = $service->review($this->student->id, $command);
        $this->online('requested');
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm($this->student->id, $command, $review['review_token']);
    }

    public function testAVoidTargetsTheCurrentExternalDecisionRatherThanTheOnlineStreamHead(): void
    {
        $this->record('requested');
        $online = $this->online('requested');
        $fields = $this->fields('voided');
        $fields['target_operation_id'] = $online['operation_id'];
        $this->expectException(ValidationException::class);
        DirectoryPrivacyFixture::staff($this->sis)->review(
            $this->student->id,
            ReceivedDirectoryPrivacyRequest::from($fields)
        );
    }

    public static function sourceChanges(): iterable
    {
        foreach (['context', 'review', 'confirm'] as $phase) {
            foreach (['audit', 'actor', 'authority', 'owner', 'identity', 'online', 'date'] as $change) {
                yield $phase . ' ' . $change => [$phase, $change];
            }
        }
    }

    #[DataProvider('sourceChanges')]
    public function testRequiredAuditAndFinalSourceChangesCannotEscapeAnyStaffPhase(string $phase, string $change): void
    {
        $s = $this->sis;
        $other = $s->user();
        $fields = $this->fields();
        $command = ReceivedDirectoryPrivacyRequest::from($fields);
        $review = DirectoryPrivacyFixture::staff($s)->review($this->student->id, $command);
        $before = $s->sql->rows('sis_history_events');
        $people = $s->sql->rows('sis_persons');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($s, $other, $change): void {
            match ($change) {
                'audit' => throw new \RuntimeException('Fictional required audit failure.'),
                'actor' => $s->access->actor = $other,
                'authority' => $s->access->staff = false,
                'owner' => $s->sql->update('sis_persons', ['owner_user_id' => $other->value],
                    ['id' => $this->student->personId->value]),
                'identity' => $s->sql->update('sis_person_identifiers', ['version' => 1],
                    ['person_id' => $this->student->personId->value]),
                'online' => $this->online('requested'),
                'date' => $s->clock->time = $s->clock->now()->modify('+1 day'),
            };
        });
        $service = DirectoryPrivacyFixture::staff($s, $audit);
        try {
            match ($phase) {
                'context' => $service->context($this->student->id),
                'review' => $service->review($this->student->id, $command),
                'confirm' => $service->confirm($this->student->id, $command, $review['review_token']),
            };
            self::fail('Changed authority or sources returned a false private completion.');
        } catch (\RuntimeException $error) {
            self::assertTrue($error instanceof AccessDeniedException
                || $error instanceof ConcurrentModificationException
                || $error->getMessage() === 'Fictional required audit failure.');
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertSame($people, $s->sql->rows('sis_persons'));
        }
    }
}
