<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\AttendanceBudgetService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\RecordNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\Support\AttendanceBudgetFixture;

final class AttendanceBudgetTest extends TestCase
{
    private function fixture(): AttendanceBudgetFixture
    {
        require_once dirname(__DIR__) . '/Support/AttendanceBudgetFixture.php';
        return new AttendanceBudgetFixture();
    }
    public function testPublishedAssignmentAdjustmentsAndWithdrawalPreserveAmountsAndDoNotPostMoney(): void
    {
        $f = $this->fixture();
        $s = $f->aid->g->sis;
        $before = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $input = $f->assignment();
        $reason = "Fictional attendance estimate.\nStandard source reviewed.";
        $id = new EntityId($f->save(null, 0, $f->aid->account, $input, $reason)['id']);
        self::assertSame(75000, $f->service->show($id)['total_minor']);
        self::assertSame($reason, $f->service->show($id)['history'][0]['reason']);
        $input['costs']['books'] += 1000;
        $input['adjustment_reference'] = 'FICTIONAL.PRIVATE.EVIDENCE';
        $f->save($id, 1, $f->aid->account, $input);
        $input['active'] = false;
        $f->save($id, 2, $f->aid->account, $input);
        $r = $f->service->show($id);
        self::assertSame(76000, $r['total_minor']);
        self::assertFalse($r['definition']['active']);
        self::assertSame(75000, array_sum($r['history'][0]['definition']['costs']));
        self::assertCount(3, $r['history']);
        self::assertSame($before, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }
    public function testNewStandardPublicationsCannotRewriteEarlierStudentBudgets(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save(null, 0, $f->aid->account, $f->assignment())['id']);
        $before = $f->service->show($id);
        $next = $f->input;
        $next['costs']['tuition'] += 1000;
        $f->save($f->preset, 1, null, $next);
        self::assertSame($before['definition'], $f->service->show($id)['definition']);
        self::assertSame(1, $before['definition']['preset']['version']);
        $assignment = $f->assignment();
        $assignment['costs'] = $next['costs'];
        $f->save($id, 1, $f->aid->account, $assignment);
        self::assertSame(2, $f->service->show($id)['definition']['preset']['version']);
    }

    public function testBudgetPresetPageVerifiesTheExtraPublicationAfterAudit(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        require_once dirname(__DIR__) . '/Support/AttendanceBudgetFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $s = $workflow->sis;
            $f = new AttendanceBudgetFixture($s);
            $ids = [$f->preset->value];
            for ($number = 1; $number <= 20; $number++) {
                $preset = array_replace($f->input, ['name' => 'Fictional preset ' . $number]);
                $ids[] = $f->save(null, 0, null, $preset)['id'];
            }
            sort($ids);
            $first = $f->service->index();
            self::assertSame(array_slice($ids, 0, 20), array_column($first['items'], 'id'));
            self::assertSame($ids[19], $first['next_after']);
            $stream = $s->sql->one('sis_history_streams', ['aggregate_id' => $ids[20]]);
            $event = $s->sql->rows('sis_history_events', ['stream_id' => $stream['id']], 1)[0];
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::once())->method('record')->willReturnCallback(static function () use (
                $s,
                $event,
            ): void {
                $s->sql->update('sis_history_events', ['sealed_event' => 'damaged fictional budget'], [
                    'id' => $event['id'],
                ]);
            });
            try {
                $f->make($audit)->index();
                self::fail('A damaged budget provided the continuation for the preset list.');
            } catch (CorruptHistoryException) {
                $next = $f->service->index(after: new EntityId($ids[19]));
                self::assertSame([$ids[20]], array_column($next['items'], 'id'));
                self::assertSame($ids[19], $next['after']);
            }
        } finally {
            $workflow->close();
        }
    }
    public function testRetiredPresetAndChangedCurrentTermDoNotPreventHistoricalReadOrWithdrawal(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save(null, 0, $f->aid->account, $f->assignment())['id']);
        $next = $f->input;
        $next['active'] = false;
        $f->save($f->preset, 1, null, $next);
        $f->aid->g->sis->sql->update('sis_terms', ['ends_on' => '2026-12-21'], ['id' => $next['term_id']]);
        self::assertSame('2026-12-20', $f->service->show($id)['definition']['term']['ends_on']);
        $input = $f->assignment();
        $input['active'] = false;
        $f->save($id, 1, $f->aid->account, $input);
        self::assertFalse($f->service->show($id)['definition']['active']);
    }
    public function testOwnerReadsOnlyOwnCuratedEstimatesWithoutPrivateReasonsOrReferences(): void
    {
        $f = $this->fixture();
        $input = $f->assignment();
        $input['costs']['housing'] += 100;
        $input['adjustment_reference'] = 'FICTIONAL.PRIVATE.EVIDENCE';
        $id = new EntityId($f->save(null, 0, $f->aid->account, $input, 'FICTIONAL.PRIVATE.REASON')['id']);
        $f->aid->asOwner();
        $out = $f->service->show($id, 'owner');
        $json = json_encode($out, JSON_THROW_ON_ERROR);
        foreach (
            ['FICTIONAL.PRIVATE', 'actor_id', 'operation_id', 'basis_hash', 'owner_id', 'person_id',
            'adjustment_reference'] as $private
        ) {
            self::assertStringNotContainsString($private, $json);
        }
        self::assertSame(75100, $out['current']['total_minor']);
        self::assertCount(1, $f->service->index($f->aid->account, mode: 'owner')['items']);
        $f->aid->g->sis->access->actor = EntityId::generate();
        $this->expectException(AccessDeniedException::class);
        $f->service->show($id, 'owner');
    }
    public function testDuplicateAnnualAssignmentIsRejectedAndMoneyPrecisionIsRetained(): void
    {
        $f = $this->fixture();
        foreach (['JPY', 'KWD'] as $currency) {
            $input = $f->input;
            $input['currency'] = $currency;
            $id = new EntityId($f->save(null, 0, null, $input)['id']);
            self::assertSame($currency, $f->service->show($id)['definition']['currency']);
        }
        $f->save(null, 0, $f->aid->account, $f->assignment());
        $this->expectException(\InvalidArgumentException::class);
        $f->save(null, 0, $f->aid->account, $f->assignment());
    }
    public function testAdjustmentRequiresEvidenceAndNegativeMissingOrUnknownComponentsAreRejected(): void
    {
        $f = $this->fixture();
        foreach (['adjustment', 'negative', 'missing', 'extra', 'zero', 'currency', 'year'] as $bad) {
            $input = $bad === 'adjustment' ? $f->assignment() : $f->input;
            if ($bad === 'adjustment') {
                $input['costs']['housing']++;
            }
            if ($bad === 'negative') {
                $input['costs']['housing'] = -1;
            }
            if ($bad === 'missing') {
                unset($input['costs']['housing']);
            }
            if ($bad === 'extra') {
                $input['costs']['car_purchase'] = 100;
            }
            if ($bad === 'zero') {
                $input['costs'] = array_fill_keys(array_keys($input['costs']), 0);
            }
            if ($bad === 'currency') {
                $input['currency'] = 'ZZZ';
            }
            if ($bad === 'year') {
                $input['year'] = 2027;
            }
            try {
                $f->service->review(
                    null,
                    0,
                    $bad === 'adjustment' ? $f->aid->account : null,
                    $input,
                    'Fictional invalid input.'
                );
                self::fail('An invalid budget was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertCount(1, $f->service->index()['items']);
            }
        }
    }
    public function testRetirementOrIdentityChangeInvalidatesAnUnacceptedReview(): void
    {
        foreach (['retired', 'identity', 'expired'] as $change) {
            $f = $this->fixture();
            $input = $f->assignment();
            $reason = 'Fictional source review.';
            $r = $f->service->review(null, 0, $f->aid->account, $input, $reason);
            if ($change === 'retired') {
                $next = $f->input;
                $next['active'] = false;
                $f->save($f->preset, 1, null, $next);
            }
            if ($change === 'identity') {
                $a = $f->ledger->records->account($f->aid->account);
                $student = $f->aid->g->sis->admissions->student(new EntityId($a['student_id']));
                $f->aid->g->sis->sql->update(
                    'sis_persons',
                    ['family_name' => 'Changed'],
                    ['id' => $student->personId->value]
                );
            }
            if ($change === 'expired') {
                $f->aid->g->sis->clock->time = $f->aid->g->sis->clock->time->modify('+20 minutes');
            }
            try {
                $f->service->confirm(
                    new EntityId($r['proposal']['id']),
                    0,
                    $f->aid->account,
                    $input,
                    $reason,
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('A stale budget review was accepted.');
            } catch (
                \InvalidArgumentException | ValidationException | ConcurrentModificationException
            ) {
                self::assertSame([], $f->service->index($f->aid->account)['items']);
            }
        }
    }
    public function testOriginalAcceptedRetrySurvivesExpiryPublicationRetirementAndNewerStudentChanges(): void
    {
        $f = $this->fixture();
        $input = $f->assignment();
        $reason = 'Fictional original budget decision.';
        $r = $f->service->review(null, 0, $f->aid->account, $input, $reason);
        $id = new EntityId($r['proposal']['id']);
        $op = new EntityId($r['operation_id']);
        $saved = $f->service->confirm($id, 0, $f->aid->account, $input, $reason, $op, $r['review_token']);
        $next = $input;
        $next['costs']['books']++;
        $next['adjustment_reference'] = 'FICTIONAL.ADJUSTED';
        $f->save($id, 1, $f->aid->account, $next);
        $next = $f->input;
        $next['active'] = false;
        $f->save($f->preset, 1, null, $next);
        $f->aid->g->sis->clock->time = $f->aid->g->sis->clock->time->modify('+1 day');
        self::assertSame($saved, $f->service->confirm(
            $id,
            0,
            $f->aid->account,
            $input,
            $reason,
            $op,
            $r['review_token']
        ));
        self::assertSame(2, $f->service->show($id)['version']);
        self::assertSame([
            'id' => $saved['id'],
            'account_id' => $f->aid->account->value,
            'operation_id' => $op->value,
            'version' => 1,
            'event_id' => $saved['event_id'],
        ], $f->service->receipt($id, $f->aid->account, $op));
        self::assertNull($f->service->receipt($id, $f->aid->account, $id));
        self::assertNull($f->service->receipt($id, null, $op));
        $p = $f->aid->g->sis->sql->one('sis_access_permissions', ['name' => AttendanceBudgetService::ASSIGN]);
        $f->aid->g->roles->assign(GrantKind::UserPermission, $f->aid->staff, new EntityId($p['id']), false);
        $this->expectException(AccessDeniedException::class);
        $f->service->confirm($id, 0, $f->aid->account, $input, $reason, $op, $r['review_token']);
    }
    public function testReceiptCannotBeReconstructedFromTheBudgetWhenOperationEvidenceIsMissing(): void
    {
        $f = $this->fixture();
        $item = $f->service->show($f->preset)['history'][0];
        $f->aid->g->sis->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$item['operation_id']]);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->service->receipt($f->preset, null, new EntityId($item['operation_id']));
    }

    public function testPublicationReceiptsRequireTheOriginalScopeAndCurrentAuthority(): void
    {
        $f = $this->fixture();
        $publication = $f->service->show($f->preset)['history'][0];
        $operation = new EntityId($publication['operation_id']);
        $lookup = fn() => $f->service->receipt($f->preset, null, $operation);
        self::assertSame($publication['event_id'], $lookup()['event_id']);
        self::assertNull($f->service->receipt($f->preset, $f->aid->account, $operation));
        $permission = $f->aid->g->sis->sql->one('sis_access_permissions', ['name' => AttendanceBudgetService::MANAGE]);
        $f->aid->g->roles->assign(GrantKind::UserPermission, $f->aid->staff, new EntityId($permission['id']), false);
        $this->expectException(AccessDeniedException::class);
        $lookup();
    }

    public function testBudgetReceiptRejectsEvidenceDamagedDuringItsAudit(): void
    {
        $f = $this->fixture();
        $s = $f->aid->g->sis;
        $item = $f->service->show($f->preset)['history'][0];
        $operation = new EntityId($item['operation_id']);
        $before = \EventStoreFixture::historyDigest($s->sql);
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function () use ($s, $operation): void {
                $s->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid receipt'],
                    ['id' => $operation->value],
                );
            }
        );
        try {
            $f->make($audit)->receipt($f->preset, null, $operation);
            self::fail('A lookup returned a budget supported by a damaged operation receipt.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, \EventStoreFixture::historyDigest($s->sql));
            self::assertSame($item['event_id'], $f->service->receipt($f->preset, null, $operation)['event_id']);
        }
    }

    public function testDamagedProjectionIsNotRepairedOrReturned(): void
    {
        $f = $this->fixture();
        $f->aid->g->sis->sql->update('sis_attendance_budgets', ['name' => 'Changed'], ['id' => $f->preset->value]);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->service->show($f->preset);
    }

    public function testFinalAuditFailureAuthorityIdentityAndExpiryChangesRollBackTheWholeBudget(): void
    {
        foreach (['failure', 'authority', 'identity', 'expiry'] as $change) {
            $f = $this->fixture();
            $input = $f->assignment();
            $reason = 'Fictional final budget review.';
            $r = $f->service->review(null, 0, $f->aid->account, $input, $reason);
            $audit = new class ($f, $change) implements \Domain\Audit\Repository\AuditTrail {
                public bool $touched = false;
                public function __construct(private AttendanceBudgetFixture $f, private string $change)
                {
                }
                public function forSubject(EntityId $subject): array
                {
                    return $this->f->aid->g->sis->audit->forSubject($subject);
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $s = $this->f->aid->g->sis;
                    $s->audit->record($actor, $action, $subject);
                    if ($action !== 'attendance_budget.recorded') {
                        return;
                    }
                    $this->touched = true;
                    if ($this->change === 'failure') {
                        throw new \RuntimeException('Fictional audit failure.');
                    }
                    if ($this->change === 'expiry') {
                        $s->clock->time = $s->clock->time->modify('+20 minutes');
                    }
                    if ($this->change === 'identity') {
                        $a = $this->f->ledger->records->account($this->f->aid->account);
                        $student = $s->admissions->student(new EntityId($a['student_id']));
                        $s->sql->update(
                            'sis_persons',
                            ['family_name' => 'Changed'],
                            ['id' => $student->personId->value]
                        );
                    }
                    if ($this->change === 'authority') {
                        $p = $s->sql->one('sis_access_permissions', ['name' => AttendanceBudgetService::ASSIGN]);
                        $this->f->aid->g->roles->assign(
                            GrantKind::UserPermission,
                            $actor,
                            new EntityId($p['id']),
                            false
                        );
                    }
                }
            };
            try {
                $f->make($audit)->confirm(
                    new EntityId($r['proposal']['id']),
                    0,
                    $f->aid->account,
                    $input,
                    $reason,
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('A final budget fence was bypassed.');
            } catch (\RuntimeException) {
                self::assertTrue($audit->touched);
                self::assertSame([], $f->service->index($f->aid->account)['items']);
            }
        }
    }

    public function testConfirmedBudgetReadsBackWithoutRecording(): void
    {
        $f = $this->fixture();
        $sql = $f->aid->g->sis->sql;
        $input = $f->assignment();
        $reason = 'Fictional read-back budget decision.';
        $r = $f->service->review(null, 0, $f->aid->account, $input, $reason);
        $args = [new EntityId($r['proposal']['id']), 0, $f->aid->account, $input, $reason,
            new EntityId($r['operation_id']), $r['review_token']];
        $before = [$sql->rows('sis_audit'), $sql->rows('sis_history_events')];
        try {
            $f->service->confirmed(...$args);
            self::fail('An unconfirmed budget read back.');
        } catch (RecordNotFoundException) {
        }
        self::assertSame($before, [$sql->rows('sis_audit'), $sql->rows('sis_history_events')]);
        $saved = $f->service->confirm(...$args);
        $after = [$sql->rows('sis_audit'), $sql->rows('sis_history_events')];
        self::assertSame($saved, $f->service->confirmed(...$args));
        self::assertSame($after, [$sql->rows('sis_audit'), $sql->rows('sis_history_events')]);
        $changed = $args;
        $changed[4] = 'Fictional different reason.';
        $this->expectException(AccessDeniedException::class);
        $f->service->confirmed(...$changed);
    }
}
