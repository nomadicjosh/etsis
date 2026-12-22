<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\SapOutcomeFixture;

final class SapOutcomeTest extends TestCase
{
    private function fixture(): SapOutcomeFixture
    {
        require_once dirname(__DIR__) . '/Support/SapOutcomeFixture.php';
        return new SapOutcomeFixture();
    }
    public function testDecisionActualDeliveryAndOwnerAcknowledgmentPreserveOriginalNoticeAndMoney(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $id = new EntityId($f->save(null, 0, $f->decision())['id']);
        $r = $f->service->show($id);
        self::assertSame('satisfactory', $r['summary']['outcome']);
        self::assertTrue($r['summary']['notice_pending']);
        $f->save($id, 1, ['kind' => 'delivery', 'notice_id' => $r['summary']['notice_id'],
             'channel' => 'email', 'matches_notice' => true,

            'reference' => 'FICTIONAL.PRIVATE.DELIVERY', 'occurred_on' => '2026-12-21']);
        self::assertFalse($f->service->show($id)['summary']['notice_pending']);
        $f->sap->aid->asOwner();
        $owner = $f->service->show($id, 'owner');
        self::assertStringNotContainsString('PRIVATE', json_encode($owner, JSON_THROW_ON_ERROR));
        $f->save($id, 2, ['kind' => 'acknowledgment', 'notice_id' => $r['summary']['notice_id']], 'owner');
        self::assertTrue($f->service->show($id, 'owner')['summary']['acknowledged']);
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }
    public function testFailedFirstEvaluationCanHaveOnlyOnePeriodWarningAndUnknownHistoryCannot(): void
    {
        $f = $this->fixture();
        $f->failAssessment();
        $input = $f->decision(true);
        $input['prior_status'] = 'unknown';
        $input['prior_reference'] = null;
        try {
            $f->save(null, 0, $input);
            self::fail('Unknown history received a warning.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $f->sap->aid->g->sis->sql->rows('sis_sap_outcomes'));
        }
        $id = new EntityId($f->save(null, 0, $f->decision(true))['id']);
        self::assertSame('warning', $f->service->show($id)['summary']['outcome']);
    }
    public function testConsecutiveWarningCannotResetTheGenuinePriorPosition(): void
    {
        $f = $this->fixture();
        $f->failAssessment();
        $id = new EntityId($f->save(null, 0, $f->decision(true))['id']);
        $f->advanceAssessment();
        $input = $f->decision(true);
        $input['prior_status'] = $input['prior_reference'] = null;
        $input['occurred_on'] = '2027-05-21';
        try {
            $f->save($id, 1, $input);
            self::fail('A consecutive warning was granted.');
        } catch (\InvalidArgumentException) {
            self::assertSame(1, $f->service->show($id)['version']);
        }
        $input['warning'] = false;
        $f->save($id, 1, $input);
        $r = $f->service->show($id);
        self::assertSame('ineligible', $r['summary']['outcome']);
        self::assertSame('warning', $r['state']['decision']['baseline']['status']);
        self::assertSame(1, $r['state']['decision']['baseline']['decision_version']);
    }
    public function testVoidPreservesNoticeAndCannotMoveARecordedWarningToAnotherPeriod(): void
    {
        $f = $this->fixture();
        $f->failAssessment();
        $input = $f->decision(true);
        $id = new EntityId($f->save(null, 0, $input)['id']);
        $r = $f->service->show($id);
        $f->save($id, 1, ['kind' => 'void', 'notice_id' => $r['summary']['notice_id'], 'occurred_on' => '2026-12-21']);
        $r = $f->service->show($id);
        self::assertSame('voided', $r['summary']['outcome']);
        self::assertSame($input['period_id'], $r['state']['decision']['period']['id']);
        $s = $f->sap->aid->g->sis;
        $other = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace(
            $s->sql->one('sis_terms', ['id' => $f->next->value]),
            ['id' => $other->value, 'code' => 'FICT.LATER', 'starts_on' => '2027-09-01', 'ends_on' => '2027-12-20']
        ));
        $input['period_id'] = $other->value;
        try {
            $f->save($id, 2, $input);
            self::fail('A void moved the warning forward.');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $f->service->show($id)['version']);
        }
        $input['period_id'] = $f->next->value;
        $f->save($id, 2, $input);
        self::assertCount(3, $f->service->show($id)['history']);
    }
    public function testAssessmentCorrectionsFlagPriorOutcomeWithoutRewritingOriginalNotice(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save(null, 0, $f->decision())['id']);
        $before = $f->service->show($id);
        $f->failAssessment();
        $after = $f->service->show($id);
        self::assertFalse($after['summary']['source_current']);
        self::assertSame($before['state']['decision'], $after['state']['decision']);
        $f->save($id, 1, $f->decision(true));
        $r = $f->service->show($id);
        self::assertTrue($r['summary']['source_current']);
        self::assertTrue($r['summary']['notice_pending']);
        self::assertNotSame($before['summary']['notice_id'], $r['summary']['notice_id']);
    }
    public function testReadsDoNotAcknowledgeAndOtherOwnersCannotReadOrMutate(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $id = new EntityId($f->save(null, 0, $f->decision())['id']);
        $before = $s->sql->rows('sis_history_events');
        $f->sap->aid->asOwner();
        $f->service->show($id, 'owner');
        $f->service->index($f->sap->aid->student, mode: 'owner');
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        try {
            $f->save($id, 1, $f->decision(), 'owner');
            self::fail('An owner made a staff decision.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
        $s->access->actor = $s->user();
        $this->expectException(AccessDeniedException::class);
        $f->service->show($id, 'owner');
    }
    public function testPriorPublicationsAnnualReviewsAndTimeframeRulesDoNotGrantWarnings(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        self::assertArrayNotHasKey('outcomes', $f->sap->service->show($f->sap->policy)['history'][0]['definition']);
        $p = $f->sap->input;
        $p['frequency'] = 'annual';
        try {
            $f->sap->save($f->sap->policy, 2, null, $p);
            self::fail('Annual review allowed warnings.');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $f->sap->service->show($f->sap->policy)['version']);
        }
        $m = $f->sap->assessment();
        $m['policy_version'] = 2;
        $m['remaining_milli'] = 150001;
        $f->sap->save($f->assessment, 1, $f->sap->aid->student, $m);
        try {
            $f->save(null, 0, $f->decision(true));
            self::fail('Maximum timeframe failure received warning.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $s->sql->rows('sis_sap_outcomes'));
        }
        $f->save(null, 0, $f->decision());
        self::assertCount(1, $f->service->index($f->sap->aid->student)['items']);
    }
    public function testUnacceptedReviewsExpireAndRecheckSourcePeriodIdentityAndActualSqlDuties(): void
    {
        foreach (['expiry', 'source', 'period', 'identity', 'authority'] as $change) {
            $f = $this->fixture();
            $s = $f->sap->aid->g->sis;
            $input = $f->decision();
            $r = $f->service->review(null, 0, $f->sap->aid->student, $input, 'Fictional pending decision.');
            if ($change === 'expiry') {
                $s->clock->time = $s->clock->time->modify('+20 minutes');
            }
            if ($change === 'source') {
                $f->failAssessment();
            }
            if ($change === 'period') {
                $s->sql->update('sis_terms', ['ends_on' => '2027-05-21'], ['id' => $f->next->value]);
            }
            if ($change === 'identity') {
                $s->sql->update(
                    'sis_persons',
                    ['owner_user_id' => $s->user()->value],
                    ['id' => $s->admissions->student($f->sap->aid->student)->personId->value]
                );
            }
            if ($change === 'authority') {
                $p = $s->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapOutcomeService::DECIDE]);
                $f->sap->aid->g->roles->assign(
                    \Domain\Access\Enum\GrantKind::UserPermission,
                    $s->access->actor,
                    new EntityId($p['id']),
                    false
                );
            }
            try {
                $f->service->confirm(
                    new EntityId($r['proposal']['id']),
                    0,
                    $f->sap->aid->student,
                    $input,
                    'Fictional pending decision.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('A stale decision committed.');
            } catch (ConcurrentModificationException | AccessDeniedException | ValidationException) {
                self::assertSame([], $s->sql->rows('sis_sap_outcomes'));
            }
        }
    }
    public function testDecisionThroughTheBusesReadsBackItsReceiptWithoutRecording(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $f = $this->fixture();
        $buses = new \ServiceBuses($f->service);
        $sql = $f->sap->aid->g->sis->sql;
        $input = $f->decision();
        $r = $buses->queries()->execute(new \Domain\Aid\Query\ReviewSapOutcomeQuery(
            null,
            0,
            $f->sap->aid->student,
            $input,
            'Fictional decision.',
            'staff',
        ));
        $values = [new EntityId($r['proposal']['id']), 0, $f->sap->aid->student, $input, 'Fictional decision.',
            new EntityId($r['operation_id']), $r['review_token'], 'staff'];
        $audit = count($sql->rows('sis_audit'));
        try {
            $buses->queries()->execute(new \Domain\Aid\Query\RecordedSapOutcomeQuery(...$values));
            self::fail('An unrecorded SAP outcome was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertCount($audit, $sql->rows('sis_audit'));
        }
        $buses->commands()->execute(new \Domain\Aid\Command\RecordSapOutcomeCommand(...$values));
        $audit = count($sql->rows('sis_audit'));
        $events = count($sql->rows('sis_history_events'));
        $receipt = $buses->queries()->execute(new \Domain\Aid\Query\RecordedSapOutcomeQuery(...$values));
        self::assertSame($r['operation_id'], $receipt['operation_id']);
        self::assertCount($audit, $sql->rows('sis_audit'));
        self::assertCount($events, $sql->rows('sis_history_events'));
        self::assertSame(
            $receipt,
            $buses->queries()->execute(new \Domain\Aid\Query\SapOutcomeReceiptQuery(...$values)),
        );
        self::assertCount($audit + 1, $sql->rows('sis_audit'));
        $this->expectException(AccessDeniedException::class);
        $values[4] = 'A different fictional decision.';
        $buses->queries()->execute(new \Domain\Aid\Query\RecordedSapOutcomeQuery(...$values));
    }

    public function testAcceptedRetryAfterLaterNoticeActionsAndExpiryRetainsItsOriginalReceipt(): void
    {
        $f = $this->fixture();
        $input = $f->decision();
        $r = $f->service->review(null, 0, $f->sap->aid->student, $input, 'Fictional decision.');
        $confirm = fn(bool $readOnly = false, ?\Domain\Aid\Service\SapOutcomeService $service = null) =>
            ($service ?? $f->service)->confirm(
                new EntityId($r['proposal']['id']),
                0,
                $f->sap->aid->student,
                $input,
                'Fictional decision.',
                new EntityId($r['operation_id']),
                $r['review_token'],
                readOnly: $readOnly,
            );
        $before = $f->sap->aid->g->sis->sql->rows('sis_history_events');
        try {
            $confirm(true);
            self::fail('A receipt read submitted an unaccepted decision.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f->sap->aid->g->sis->sql->rows('sis_history_events'));
        }
        $saved = $confirm();
        self::assertSame($r['operation_id'], $saved['operation_id']);
        $id = new EntityId($saved['id']);
        $f->save($id, 1, ['kind' => 'void', 'notice_id' => $r['proposal']['definition']['notice_id'],
             'occurred_on' => '2026-12-21']);
        $f->sap->aid->g->sis->clock->time = $f->sap->aid->g->sis->clock->time->modify('+2 hours');
        self::assertSame($saved, $confirm(true));
        self::assertSame($saved, $confirm());
        $sis = $f->sap->aid->g->sis;
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::once())->method('record')->with($sis->access->actor, 'sap_outcome.receipt_read', $id)
            ->willReturnCallback(static function () use ($sis, $r): void {
                $sis->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid SAP outcome receipt'],
                    ['id' => $r['operation_id']],
                );
            });
        try {
            $confirm(true, $f->make($audit));
            self::fail('Lookup returned the SAP outcome after its protected receipt changed.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($saved, $confirm(true));
        }
        self::assertSame('voided', $f->service->show($id)['summary']['outcome']);
    }
    public function testDamagedHeaderFailsClosedAndFinalAuditFailuresRollBackTheWholeDecision(): void
    {
        foreach (['failure', 'expiry', 'period', 'authority'] as $change) {
            $f = $this->fixture();
            $s = $f->sap->aid->g->sis;
            $audit = new class ($s, $f->next, $change) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private \SisFixture $s, private EntityId $period, private string $change)
                {
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'sap_outcome.recorded') {
                        return;
                    }
                    if ($this->change === 'failure') {
                        throw new \RuntimeException('Fictional required audit failure.');
                    }
                    if ($this->change === 'expiry') {
                        $this->s->clock->time = $this->s->clock->time->modify('+20 minutes');
                    }
                    if ($this->change === 'period') {
                        $this->s->sql->update('sis_terms', ['ends_on' => '2027-05-21'], ['id' => $this->period->value]);
                    }
                    if ($this->change === 'authority') {
                        $this->s->sql->execute(
                            'DELETE FROM sis_access_user_permissions WHERE user_id = ?',
                            [$actor->value]
                        );
                    }
                }
            };
            $f->service = $f->make($audit);
            $before = $s->sql->rows('sis_history_events');
            try {
                $f->save(null, 0, $f->decision());
                self::fail('A final fence failed.');
            } catch (\RuntimeException | ConcurrentModificationException | AccessDeniedException) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertSame([], $s->sql->rows('sis_sap_outcomes'));
            }
        }
        $f = $this->fixture();
        $id = new EntityId($f->save(null, 0, $f->decision())['id']);
        $f->sap->aid->g->sis->sql->update('sis_sap_outcomes', ['notice_pending' => 0], ['id' => $id->value]);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->service->show($id);
    }
    public function testMistakenDeliveryCanBeVoidedWithoutChangingTheOutcomeOrLosingTheOriginalReceipt(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save(null, 0, $f->decision())['id']);
        $r = $f->service->show($id);
        $notice = $r['summary']['notice_id'];
        $f->save($id, 1, ['kind' => 'delivery', 'notice_id' => $notice, 'channel' => 'email',
            'matches_notice' => true, 'reference' => 'FICTIONAL.WRONG.RECEIPT', 'occurred_on' => '2026-12-21']);
        $f->save($id, 2, ['kind' => 'delivery_voided', 'notice_id' => $notice,
            'receipt_version' => 2, 'occurred_on' => '2026-12-21']);
        $r = $f->service->show($id);
        self::assertSame('satisfactory', $r['summary']['outcome']);
        self::assertTrue($r['summary']['notice_pending']);
        self::assertTrue($r['state']['deliveries'][0]['voided']);
        self::assertSame('FICTIONAL.WRONG.RECEIPT', $r['state']['deliveries'][0]['receipt']['reference']);
    }
    public function testSkippedCoveredPeriodsAndLaterPolicyPublicationsCannotResetWarningAuthority(): void
    {
        foreach (['skipped_period', 'new_policy'] as $change) {
            $f = $this->fixture();
            $f->failAssessment();
            $id = new EntityId($f->save(null, 0, $f->decision(true))['id']);
            $f->advanceAssessment();
            $s = $f->sap->aid->g->sis;
            $m = $f->sap->assessment();
            $m['gpa_milli'] = 1900;
            if ($change === 'skipped_period') {
                $s->clock->time = new \DateTimeImmutable('2027-08-21T12:00:00Z');
                $m['term_id'] = $f->next->value;
                $m['evaluated_on'] = '2027-08-21';
                $m['policy_version'] = 2;
                $f->assessment = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
                $f->next = EntityId::generate();
                $s->sql->insert('sis_terms', array_replace(
                    $s->sql->one('sis_terms', ['id' => $s->term->value]),
                    ['id' => $f->next->value, 'code' => 'FICT.FALL27', 'starts_on' => '2027-09-01',
                    'ends_on' => '2027-12-20',
                    'add_drop_ends_on' => '2027-09-10']
                ));
            } else {
                $f->sap->input['name'] = 'Fictional revised SAP policy';
                $f->sap->save($f->sap->policy, 2, null, $f->sap->input);
                $m['term_id'] = $f->sap->service->show($f->assessment)['definition']['term']['id'];
                $m['evaluated_on'] = '2027-05-21';
                $m['policy_version'] = 3;
                $f->sap->save($f->assessment, 1, $f->sap->aid->student, $m);
            }
            $input = $f->decision(true);
            $input['prior_status'] = $input['prior_reference'] = null;
            $input['occurred_on'] = $s->clock->now()->format('Y-m-d');
            try {
                $f->save($id, 1, $input);
                self::fail('A warning sequence was reset.');
            } catch (\InvalidArgumentException) {
                self::assertSame('warning', $f->service->show($id)['summary']['outcome']);
            }
        }
    }
}
