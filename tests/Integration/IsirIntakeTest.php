<?php

declare(strict_types=1);

namespace Tests\Integration;

use Closure;
use Domain\Aid\Service\IsirService;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;
use Tests\Support\WorkflowRecoveryFixture;

final class IsirIntakeTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
    }

    public function testReceiptMatchingReviewCorrectionAndDuplicateLineage(): void
    {
        $f = new IsirFixture();
        $one = $f::source();
        $id = IsirSchema::id($one);
        self::assertTrue($f->service->receive($one));
        self::assertFalse($f->service->receive($one));
        $copy = $one;
        $copy['source_reference'] = 'FICTIONAL.REDELIVERY';
        self::assertFalse($f->service->receive($copy));
        self::assertCount(1, $f->service->page()['items']);
        $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
        $f->decide($id, 2, 'reviewed', 'reviewed');
        $r = $f->service->show($id);
        self::assertSame('reviewed', $r['state']['disposition']);
        self::assertSame($f->person->id->value, $r['state']['person']['person_id']);
        self::assertStringNotContainsString('fingerprint', json_encode($r, JSON_THROW_ON_ERROR));
        self::assertTrue($f->service->receive($f::source(3)));
        self::assertSame('pending', $f->service->show($id)['state']['disposition']);
        $f->decide($id, 4, 'reviewed', 'reviewed');
        self::assertTrue($f->service->receive($f::source(2)));
        $r = $f->service->show($id);
        self::assertSame(3, $r['state']['latest']);
        self::assertSame('reviewed', $r['state']['disposition']);
        self::assertCount(6, $r['history']);
        self::assertCount(3, $r['state']['transactions']);
        $f->decide($id, 6, 'matched', $f->person->institutionalId->value);
        self::assertSame('pending', $f->service->show($id)['state']['disposition']);
    }

    public function testChangedSourceNeverOverwritesAReceivedTransaction(): void
    {
        $f = new IsirFixture();
        $f->service->receive($f::source());
        $changed = $f::source();
        $changed['sai'] = 500;
        $this->expectException(ConcurrentModificationException::class);
        $f->service->receive($changed);
    }

    public function testOriginalIsirDecisionReceiptSurvivesALaterCorrectionAndRejectsDamagedProof(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new WorkflowRecoveryFixture();
        try {
            $this->verifyOriginalDecisionReceipt(new IsirFixture($workflow->sis));
        } finally {
            $workflow->close();
        }
    }

    private function verifyOriginalDecisionReceipt(IsirFixture $f): void
    {
        $source = $f::source();
        $id = IsirSchema::id($source);
        $f->service->receive($source);
        $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
        $match = $f->service->show($id)['history'][1];
        $operation = new EntityId($match['operation_id']);
        $f->decide($id, 2, 'unmatched', 'remove');
        $case = $f->verification();
        $expected = ['application_id' => $id->value, 'operation_id' => $operation->value,
            'action' => 'matched', 'version' => 2, 'current_version' => 3, 'recorded_at' => $match['recorded_at']];
        self::assertSame($expected, $case->receipt($id, $operation));
        self::assertNull($case->receipt($id, EntityId::generate()));

        $audit = new class ($f->sis->audit, static function () use ($f, $operation): void {
            $f->sis->sql->update(
                'sis_history_operations',
                ['sealed_receipt' => 'invalid'],
                ['id' => $operation->value]
            );
        }) implements AuditTrail {
            public function __construct(private AuditTrail $inner, private Closure $damage)
            {
            }

            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $this->inner->record($actor, $action, $subject);
                if ($action === 'isir.decision_receipt_read') {
                    ($this->damage)();
                }
            }

            public function forSubject(EntityId $subject): array
            {
                return $this->inner->forSubject($subject);
            }
        };
        try {
            $f->verification($audit)->receipt($id, $operation);
            self::fail('Returned an ISIR decision after its receipt was damaged.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($expected, $case->receipt($id, $operation));
        }
        self::assertNull($f->service->show($id)['state']['person']);
    }

    public function testQueueVerifiesItsContinuationAndRefusesAnEmptyPageChangedDuringAudit(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new WorkflowRecoveryFixture();
        try {
            $this->verifyQueuePage(new IsirFixture($workflow->sis));
        } finally {
            $workflow->close();
        }
    }

    private function verifyQueuePage(IsirFixture $f): void
    {
        $sources = [];
        foreach (range(1, 22) as $number) {
            $source = $f::source();
            $source['application_uuid'] = sprintf('11111111-2222-4333-8444-%012d', $number);
            $sources[IsirSchema::id($source)->value] = $source;
        }
        ksort($sources);
        $after = new EntityId(array_key_last($sources));
        $unfiled = array_pop($sources);
        foreach ($sources as $source) {
            self::assertTrue($f->service->receive($source));
        }
        $first = $f->service->page();
        self::assertNull($first['after']);
        self::assertSame(array_slice(array_keys($sources), 0, 20), array_column($first['items'], 'id'));
        $cursor = new EntityId($first['next_after']);
        $second = $f->service->page($cursor);
        self::assertSame($cursor->value, $second['after']);
        self::assertSame([array_key_last($sources)], array_column($second['items'], 'id'));
        self::assertNull($second['next_after']);

        $end = new EntityId($second['items'][0]['id']);
        $empty = ['after' => $end->value, 'items' => [], 'next_after' => null];
        self::assertSame($empty, $f->service->page($end));
        $audit = new class ($f->sis->audit, static fn() => $f->service->receive($unfiled)) implements AuditTrail {
            public function __construct(private AuditTrail $inner, private Closure $publish)
            {
            }

            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $this->inner->record($actor, $action, $subject);
                if ($action === 'isir.queue_read') {
                    ($this->publish)();
                }
            }

            public function forSubject(EntityId $subject): array
            {
                return $this->inner->forSubject($subject);
            }
        };
        try {
            $f->make($audit)->page($end);
            self::fail('The audit changed the requested queue position.');
        } catch (ConcurrentModificationException) {
            self::assertSame($empty, $f->service->page($end));
        }
        self::assertTrue($f->service->receive($unfiled));
        self::assertSame([$after->value], array_column($f->service->page($end)['items'], 'id'));
    }

    public function testRejectedAndVerificationSelectedTransactionsRequireFollowup(): void
    {
        $f = new IsirFixture();
        $source = $f::source();
        $source['verification'] = 'V5';
        $source['rejects'] = ['13'];
        $f->service->receive($source);
        $id = IsirSchema::id($source);
        $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
        try {
            $f->service->review($id, 2, 'reviewed', 'reviewed', 'Fictional bypass.', false);
            self::fail('Flagged ISIR was marked reviewed.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
        $f->decide($id, 2, 'reviewed', 'needs_followup');
        self::assertSame('needs_followup', $f->service->show($id)['state']['disposition']);
        $f->decide($id, 3, 'reviewed', 'excluded');
        self::assertSame('excluded', $f->service->show($id)['state']['disposition']);
    }

    public function testMatchingRequiresDeliberateIdentifierVerificationAndCannotCreatePeople(): void
    {
        $f = new IsirFixture();
        $f->service->receive($f::source());
        $before = count($f->sis->sql->rows('sis_persons'));
        try {
            $f->service->review(
                IsirSchema::id($f::source()),
                1,
                'matched',
                $f->person->institutionalId->value,
                'Fictional verification missing.',
                false
            );
            self::fail('Unverified match accepted.');
        } catch (\InvalidArgumentException) {
            self::assertSame($before, count($f->sis->sql->rows('sis_persons')));
        }
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $f->service->review(
            IsirSchema::id($f::source()),
            1,
            'matched',
            'NOT-AN-EXISTING-ID',
            'Fictional new person attempt.',
            true,
        );
    }

    public function testDecisionThroughTheBusesReadsBackItsReceiptWithoutRecording(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $f = new IsirFixture();
        $buses = new \ServiceBuses($f->service);
        $id = IsirSchema::id($f::source());
        $f->service->receive($f::source());
        $choice = $f->person->institutionalId->value;
        $reason = 'Fictional bus-dispatched person match.';
        $r = $buses->queries()->execute(
            new \Domain\Aid\Query\ReviewIsirDecisionQuery($id, 1, 'matched', $choice, $reason, true),
        );
        $values = [$id, 1, 'matched', $choice, $reason, new EntityId($r['operation_id']), $r['review_token'], true];
        $audit = count($f->sis->sql->rows('sis_audit'));
        $events = count($f->sis->sql->rows('sis_history_events'));
        try {
            $buses->queries()->execute(new \Domain\Aid\Query\RecordedIsirDecisionQuery(...$values));
            self::fail('An unrecorded decision was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertCount($audit, $f->sis->sql->rows('sis_audit'));
            self::assertCount($events, $f->sis->sql->rows('sis_history_events'));
        }
        $buses->commands()->execute(new \Domain\Aid\Command\RecordIsirDecisionCommand(...$values));
        $audit = count($f->sis->sql->rows('sis_audit'));
        $events = count($f->sis->sql->rows('sis_history_events'));
        $receipt = $buses->queries()->execute(new \Domain\Aid\Query\RecordedIsirDecisionQuery(...$values));
        self::assertSame(2, $receipt['version']);
        self::assertSame($receipt, $f->service->confirm(...$values));
        self::assertCount($audit, $f->sis->sql->rows('sis_audit'));
        self::assertCount($events, $f->sis->sql->rows('sis_history_events'));
        $this->expectException(AccessDeniedException::class);
        $values[4] = 'A different fictional reason.';
        $buses->queries()->execute(new \Domain\Aid\Query\RecordedIsirDecisionQuery(...$values));
    }

    public function testSourceChangeInvalidatesReviewAndAcceptedRetrySurvivesExpiry(): void
    {
        $f = new IsirFixture();
        $id = IsirSchema::id($f::source());
        $f->service->receive($f::source());
        $choice = $f->person->institutionalId->value;
        $reason = 'Fictional source-bound person match.';
        $r = $f->service->review($id, 1, 'matched', $choice, $reason, true);
        $operation = new EntityId($r['operation_id']);
        $saved = $f->service->confirm($id, 1, 'matched', $choice, $reason, $operation, $r['review_token'], true);
        $f->sis->clock->time = $f->sis->clock->time->modify('+1 day');
        self::assertSame(
            $saved,
            $f->service->confirm($id, 1, 'matched', $choice, $reason, $operation, $r['review_token'], true),
        );
        $stale = $f->service->review($id, 2, 'reviewed', 'reviewed', $reason, false);
        $f->service->receive($f::source(2));
        $this->expectException(ConcurrentModificationException::class);
        $f->service->confirm(
            $id,
            2,
            'reviewed',
            'reviewed',
            $reason,
            new EntityId($stale['operation_id']),
            $stale['review_token'],
            false
        );
    }

    public function testDedicatedCurrentSqlDutiesAreRequiredEvenForAnOtherwisePermittedStaffSession(): void
    {
        $f = new IsirFixture();
        $permission = $f->sis->sql->one('sis_access_permissions', ['name' => IsirService::READ]);
        $f->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $f->sis->access->actor,
            new EntityId($permission['id']),
            false
        );
        $this->expectException(AccessDeniedException::class);
        $f->service->page();
    }

    public function testUnknownPayloadFieldsCannotBecomeTaxOrSsnStorage(): void
    {
        $f = new IsirFixture();
        $source = $f::source();
        $source['tax_information'] = 'Fictional prohibited content';
        $this->expectException(\InvalidArgumentException::class);
        $f->service->receive($source);
    }

    public function testExpiredReviewChangedPersonAndChangedIntentCannotBeConfirmed(): void
    {
        foreach (['expired', 'person', 'reason'] as $change) {
            $f = new IsirFixture();
            $f->service->receive($f::source());
            $id = IsirSchema::id($f::source());
            $choice = $f->person->institutionalId->value;
            $reason = 'Fictional exact reviewed matching intent.';
            $r = $f->service->review($id, 1, 'matched', $choice, $reason, true);
            if ($change === 'expired') {
                $f->sis->clock->time = $f->sis->clock->time->modify('+20 minutes');
            } elseif ($change === 'person') {
                $f->sis->sql->update('sis_persons', ['given_name' => 'Corrected'], ['id' => $f->person->id->value]);
            } else {
                $reason = 'Different fictional intent.';
            }
            try {
                $f->service->confirm(
                    $id,
                    1,
                    'matched',
                    $choice,
                    $reason,
                    new EntityId($r['operation_id']),
                    $r['review_token'],
                    true
                );
                self::fail('A stale or changed review was accepted.');
            } catch (\Domain\Shared\Exception\ValidationException | ConcurrentModificationException) {
                self::assertSame(1, $f->service->show($id)['version']);
            }
        }
    }

    public function testFinalAuditAuthorityOrPersonChangesRollBackTheDecision(): void
    {
        foreach (['authority', 'person', 'time'] as $change) {
            $f = new IsirFixture();
            $f->service->receive($f::source());
            $id = IsirSchema::id($f::source());
            $choice = $f->person->institutionalId->value;
            $reason = 'Fictional final authorization fence.';
            $r = $f->service->review($id, 1, 'matched', $choice, $reason, true);
            $callback = static function () use ($f, $change): void {
                if ($change === 'authority') {
                    $p = $f->sis->sql->one('sis_access_permissions', ['name' => IsirService::REVIEW]);
                    $f->roles->assign(
                        \Domain\Access\Enum\GrantKind::UserPermission,
                        $f->sis->access->actor,
                        new EntityId($p['id']),
                        false
                    );
                } elseif ($change === 'person') {
                    $f->sis->sql->update('sis_persons', ['family_name' => 'Changed'], ['id' => $f->person->id->value]);
                } else {
                    $f->sis->clock->time = $f->sis->clock->time->modify('+20 minutes');
                }
            };
            $audit = new class ($f->sis->audit, $callback) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(
                    private \Domain\Audit\Repository\AuditTrail $inner,
                    private \Closure $callback,
                ) {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $this->inner->record($actor, $action, $subject);
                    if ($action === 'isir.decision_recorded') {
                        ($this->callback)();
                    }
                }
                public function forSubject(EntityId $subject): array
                {
                    return $this->inner->forSubject($subject);
                }
            };
            try {
                $f->make($audit)->confirm(
                    $id,
                    1,
                    'matched',
                    $choice,
                    $reason,
                    new EntityId($r['operation_id']),
                    $r['review_token'],
                    true
                );
                self::fail('A final authority, identity or expiry change was ignored.');
            } catch (AccessDeniedException | ConcurrentModificationException) {
                self::assertSame(1, $f->service->show($id)['version']);
                self::assertNull($f->service->show($id)['state']['person']);
            }
        }
    }

    public function testDamagedRoutingProjectionCannotBecomeHistoricalAuthority(): void
    {
        $f = new IsirFixture();
        $f->service->receive($f::source());
        $id = IsirSchema::id($f::source());
        $f->sis->sql->update('sis_isir_applications', ['disposition' => 'reviewed'], ['id' => $id->value]);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->service->show($id);
    }

    public function testUnknownPersonCanBeFollowedUpOrExcludedAndAnIncorrectMatchCanBeRemoved(): void
    {
        $f = new IsirFixture();
        $id = IsirSchema::id($f::source());
        $f->service->receive($f::source());
        $f->decide($id, 1, 'reviewed', 'needs_followup');
        self::assertNull($f->service->show($id)['state']['person']);
        $f->decide($id, 2, 'reviewed', 'excluded');
        self::assertSame('excluded', $f->service->show($id)['state']['disposition']);
        $f->decide($id, 3, 'matched', $f->person->institutionalId->value);
        $f->decide($id, 4, 'reviewed', 'reviewed');
        $f->decide($id, 5, 'unmatched', 'remove');
        $r = $f->service->show($id);
        self::assertNull($r['state']['person']);
        self::assertSame('pending', $r['state']['disposition']);
        self::assertSame($f->person->id->value, $r['history'][3]['data']['person_id']);
        $f->decide($id, 6, 'matched', $f->person->institutionalId->value);
        self::assertSame($f->person->id->value, $f->service->show($id)['state']['person']['person_id']);
    }

    public function testAwardYearsKeepSeparateSourceStreamsMatchingAndReviewDecisionsAcrossCalendarChanges(): void
    {
        $f = new IsirFixture();
        $old = $f::source();
        $new = $old;
        $new['year'] = 2027;
        $new['processed_at'] = '2026-08-09T14:34:56-05:00';
        $priorId = IsirSchema::id($old);
        $newId = IsirSchema::id($new);
        self::assertNotSame($priorId->value, $newId->value);
        $f->service->receive($old);
        $f->decide($priorId, 1, 'matched', $f->person->institutionalId->value);
        $f->decide($priorId, 2, 'reviewed', 'reviewed');
        $prior = $f->service->show($priorId);
        $f->service->receive($new);
        self::assertNull($f->service->show($newId)['state']['person']);
        $f->decide($newId, 1, 'matched', $f->person->institutionalId->value);
        $f->decide($newId, 2, 'reviewed', 'reviewed');
        $correction = $new;
        $correction['number'] = 2;
        $correction['transaction_uuid'] = $f::source(2)['transaction_uuid'];
        $f->service->receive($correction);
        self::assertSame('pending', $f->service->show($newId)['state']['disposition']);
        self::assertSame($prior, $f->service->show($priorId));
        self::assertFalse($f->service->receive($old));
        self::assertFalse($f->service->receive($new));
        $f->sis->clock->time = $f->sis->clock->time->modify('+10 years');
        self::assertSame($prior, $f->service->show($priorId));
        $years = array_column($f->service->page()['items'], 'year');
        sort($years);
        self::assertSame([2026, 2027], $years);
        self::assertSame(
            '2026-08-09T14:34:56-05:00',
            $f->service->show($newId)['state']['transactions'][1]['processed_at']
        );
    }

    public function testAReviewedDecisionCannotBeAppliedToAnotherAwardYear(): void
    {
        $f = new IsirFixture();
        $old = $f::source();
        $new = $old;
        $new['year'] = 2027;
        $f->service->receive($old);
        $f->service->receive($new);
        $reason = 'Fictional year-bound match.';
        $choice = $f->person->institutionalId->value;
        $r = $f->service->review(IsirSchema::id($old), 1, 'matched', $choice, $reason, true);
        try {
            $f->service->confirm(
                IsirSchema::id($new),
                1,
                'matched',
                $choice,
                $reason,
                new EntityId($r['operation_id']),
                $r['review_token'],
                true
            );
            self::fail('A grant crossed award years.');
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertNull($f->service->show(IsirSchema::id($new))['state']['person']);
        }
    }

    public function testTimestampPrecisionIsValidatedAndChangesConflictWithTheRetainedTransaction(): void
    {
        $f = new IsirFixture();
        $source = $f::source();
        $source['year'] = 2027;
        $source['processed_at'] = '2026-08-09T14:34:56-05:00';
        $f->service->receive($source);
        $source['processed_at'] = '2026-08-09T14:34:57-05:00';
        $this->expectException(ConcurrentModificationException::class);
        $f->service->receive($source);
    }
}
