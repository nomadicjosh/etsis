<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\IsirService;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;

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
