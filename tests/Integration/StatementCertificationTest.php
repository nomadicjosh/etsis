<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\StatementCertificationFixture;

final class StatementCertificationTest extends TestCase
{
    private function fixture(bool $settle = true): StatementCertificationFixture
    {
        require_once dirname(__DIR__) . '/Support/StatementCertificationFixture.php';
        return new StatementCertificationFixture($settle);
    }

    public function testWholeStatementFreezesActualAccountingAndSurvivesWorkingDeletionWithoutPostingMoney(): void
    {
        $f = $this->fixture();
        $s = $f->statement->f->g->sis;
        $before = [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')];
        $calls = $f->statement->f->provider->calls;
        $f->save();
        $r = $f->service->show($f->id);
        self::assertTrue($r['source_current']);
        self::assertSame('certify', $r['current']['action']);
        self::assertSame(1, $r['current']['row_count']);
        $p = $f->statement->store->load($f->working, $s->access->actor);
        $f->statement->service->remove($f->working, $p['version']);
        self::assertSame($r['history'], $f->service->show($f->id)['history']);
        self::assertSame($before, [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')]);
        self::assertSame($calls, $f->statement->f->provider->calls);
    }

    public function testUnmatchedEntriesAndBankPayoutsRefuseCertification(): void
    {
        $f = $this->fixture(false);
        $this->expectException(\InvalidArgumentException::class);
        $f->save();
    }

    public function testAccountingCorrectionFlagsTheOriginalCertificationAndReasonedReopeningPreservesIt(): void
    {
        $f = $this->fixture();
        $f->save();
        $review = $f->statement->f->service->reviewCorrection(
            $f->settlement,
            1,
            '2026-08-10',
            'Fictional processing cost correction.'
        );
        $f->statement->f->service->confirm($review['review_token']);
        self::assertFalse($f->service->show($f->id)['source_current']);
        $f->save('reopen', 1);
        $r = $f->service->show($f->id);
        self::assertSame('reopen', $r['current']['action']);
        self::assertSame('certify', $r['history'][0]['action']);
        self::assertCount(2, $r['history']);
        $past = $f->service->show($f->id, 0, 1);
        self::assertFalse($past['is_latest']);
        self::assertSame('reopen', $past['current']['action']);
        self::assertSame('certify', $past['selected']['action']);
        self::assertCount(1, $past['items']);
    }
    public function testStaleAccountingOrChangedWorkingInventoryCannotAcceptAnEarlierReview(): void
    {
        foreach (['accounting', 'inventory'] as $change) {
            $f = $this->fixture();
            $args = $f->args();
            $r = $f->service->review(...$args);
            $s = $f->statement->f->g->sis;
            if ($change === 'accounting') {
                $p = $f->statement->f->service->reviewCorrection(
                    $f->settlement,
                    1,
                    '2026-08-10',
                    'Fictional intervening offset.'
                );
                $f->statement->f->service->confirm($p['review_token']);
            } else {
                $p = $f->statement->store->load($f->working, $s->access->actor);
                $f->statement->store->save($p, $p['version']);
            }
            $before = $s->sql->rows('sis_history_events');
            try {
                $f->service->confirm(...[...$args, new EntityId($r['operation_id']), $r['review_token']]);
                self::fail('Changed statement accounting was certified.');
            } catch (\InvalidArgumentException | \Domain\Shared\Exception\ConcurrentModificationException) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertNull($f->service->show($f->id)['current']);
            }
        }
    }

    public function testOriginalReceiptSurvivesExpiryReopeningAndWorkingDeletionWithoutRestoringTheOldState(): void
    {
        $f = $this->fixture();
        $args = $f->args();
        $r = $f->service->review(...$args);
        $confirm = [...$args, new EntityId($r['operation_id']), $r['review_token']];
        $saved = $f->service->confirm(...$confirm);
        $f->save('reopen', 1);
        $s = $f->statement->f->g->sis;
        $p = $f->statement->store->load($f->working, $s->access->actor);
        $f->statement->service->remove($f->working, $p['version']);
        $s->clock->time = $s->clock->time->modify('+21 minutes');
        $before = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $f->service->confirm(...$confirm));
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame('reopen', $f->service->show($f->id)['current']['action']);
        $confirm[5] = 'Fictional altered retry reason.';
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->service->confirm(...$confirm);
    }

    public function testConfirmedReadReturnsTheConfirmationAndRecordsNothing(): void
    {
        $f = $this->fixture();
        $s = $f->statement->f->g->sis;
        $facts = static fn(): array => array_map($s->sql->rows(...), [
            'sis_history_events',
            'sis_history_operations',
            'sis_audit',
        ]);
        $args = $f->args();
        $r = $f->service->review(...$args);
        $confirm = [...$args, new EntityId($r['operation_id']), $r['review_token']];
        $before = $facts();
        try {
            $f->service->confirmed(...$confirm);
            self::fail('An unconfirmed review returned a certification.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertSame($before, $facts());
        }
        $saved = $f->service->confirm(...$confirm);
        $before = $facts();
        self::assertSame($saved, $f->service->confirmed(...$confirm));
        self::assertSame($before, $facts());
        $changed = $confirm;
        $changed[5] = 'Fictional altered retry reason.';
        try {
            $f->service->confirmed(...$changed);
            self::fail('A changed instruction read the certification.');
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertSame($before, $facts());
        }
        $s->access->actor = EntityId::generate();
        try {
            $f->service->confirmed(...$confirm);
            self::fail('Another staff member read the certification.');
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertSame($before, $facts());
        }
    }

    public function testCurrentSqlDutiesAndOwnerScopeProtectReadsAndAcceptance(): void
    {
        foreach (['sis:import:manage', 'sis:payments:reconcile', 'sis:finance:read', 'sis:finance:ledger'] as $duty) {
            $f = $this->fixture();
            $args = $f->args();
            $r = $f->service->review(...$args);
            $s = $f->statement->f->g->sis;
            $p = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $f->statement->f->g->roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($p['id']),
                false
            );
            try {
                $f->service->confirm(...[...$args, new EntityId($r['operation_id']), $r['review_token']]);
                self::fail('A revoked duty accepted statement certification.');
            } catch (\Domain\Shared\Exception\AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $f = $this->fixture();
        $s = $f->statement->f->g->sis;
        $s->access->actor = EntityId::generate();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->service->review(...$f->args('reopen'));
    }

    public function testRequiredFinalAuditSourceAuthorityAndExpiryFencesRollBackTheWholeDecision(): void
    {
        foreach (['audit', 'source', 'authority', 'expiry'] as $failure) {
            $f = $this->fixture();
            $s = $f->statement->f->g->sis;
            $audit = new class ($f, $failure) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private StatementCertificationFixture $f, private string $failure)
                {
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'processor_statement.certified') {
                        return;
                    }
                    $s = $this->f->statement->f->g->sis;
                    if ($this->failure === 'audit') {
                        throw new \RuntimeException('Fictional required certification audit failure.');
                    }
                    if ($this->failure === 'source') {
                        $p = $this->f->statement->store->load($this->f->working, $actor);
                        $this->f->statement->store->save($p, $p['version']);
                    } elseif ($this->failure === 'authority') {
                        $s->sql->execute('DELETE FROM sis_access_user_permissions WHERE user_id = ?', [$actor->value]);
                    } else {
                        $s->clock->time = $s->clock->time->modify('+21 minutes');
                    }
                }
            };
            $service = $f->make($audit);
            $args = $f->args();
            $r = $service->review(...$args);
            $before = $s->sql->rows('sis_history_events');
            try {
                $service->confirm(...[...$args, new EntityId($r['operation_id']), $r['review_token']]);
                self::fail('An invalid final certification boundary committed.');
            } catch (
                \RuntimeException | \Domain\Shared\Exception\AccessDeniedException |
                \Domain\Shared\Exception\ConcurrentModificationException
            ) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertNull($f->service->show($f->id)['current']);
            }
        }
    }

    public function testDuplicateReviewsRequireTheOriginalExpectedVersionAndTrueCompleteReview(): void
    {
        $f = $this->fixture();
        $a = $f->args();
        $no = $a;
        $no[6] = false;
        try {
            $f->service->review(...$no);
            self::fail('An unattested review was accepted.');
        } catch (\InvalidArgumentException) {
            self::assertNull($f->service->show($f->id)['current']);
        }
        $one = $f->service->review(...$a);
        $two = $f->service->review(...$a);
        $f->service->confirm(...[...$a, new EntityId($one['operation_id']), $one['review_token']]);
        $this->expectException(\Domain\Shared\Exception\ConcurrentModificationException::class);
        $f->service->confirm(...[...$a, new EntityId($two['operation_id']), $two['review_token']]);
    }

    public function testIncompleteUnsupportedDuplicateAndDifferentAmountsNeverProduceAPartialCertification(): void
    {
        foreach (['phase', 'unsupported', 'duplicate', 'amount'] as $problem) {
            $f = $this->fixture();
            $s = $f->statement->f->g->sis;
            $p = $f->statement->store->load($f->working, $s->access->actor);
            if ($problem === 'phase') {
                $p['phase'] = 'collecting';
            } elseif ($problem === 'unsupported') {
                $p['rows'][0]['type'] = 'refund';
            } elseif ($problem === 'duplicate') {
                $p['rows'][] = $p['rows'][0];
                ++$p['checked'];
            } else {
                ++$p['rows'][0]['net_minor'];
            }
            $f->statement->store->save($p, $p['version']);
            try {
                $f->save();
                self::fail('An incomplete inventory was certified.');
            } catch (\InvalidArgumentException | \Domain\Shared\Exception\ConcurrentModificationException) {
                self::assertNull($f->service->show($f->id)['current']);
            }
        }
    }

    public function testZeroFeeSourcesStillRequireTheirOwnAcceptedReconciliationAndCanBeRecertified(): void
    {
        require_once dirname(__DIR__) . '/Support/StatementCertificationFixture.php';
        $f = new StatementCertificationFixture(true, true);
        $f->save();
        self::assertTrue($f->service->show($f->id)['source_current']);
        $f->save('reopen', 1);
        $f->save('certify', 2);
        $r = $f->service->show($f->id);
        self::assertSame(3, $r['version']);
        self::assertTrue($r['source_current']);
        self::assertSame(12345, $r['current']['payout']['amount_minor']);
    }
    public function testAutomaticJournalReversalIsRefusedAndCorruptAccountingHeadersFailClosed(): void
    {
        $f = $this->fixture();
        $f->save();
        $s = $f->statement->f->g->sis;
        $r = $f->statement->f->service->show($f->settlement);
        $j = $s->journalRepository()->get(new \Domain\Finance\ValueObject\JournalId($r['definition']['journal_id']));
        $j->reverse($s->access->actor);
        try {
            $s->journalRepository()->save($j, new \Domain\Shared\EventSourcing\EventContext(
                $s->access->actor,
                $s->clock->now(),
                EntityId::generate(),
                reason: 'Fictional attempted journal reversal.'
            ));
            self::fail('An automatic settlement journal was reversed directly.');
        } catch (\DomainException) {
            self::assertTrue($f->service->show($f->id)['source_current']);
        }
        $s->sql->update(
            'sis_processor_settlements',
            ['source_hash' => str_repeat('0', 64)],
            ['id' => $f->settlement->value]
        );
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->service->show($f->id);
    }

    public function testFrozenCertificationCannotDoubleCountOrMixClearingAssetsAndCurrencies(): void
    {
        $f = $this->fixture();
        $f->save();
        $s = $f->statement->f->g->sis;
        $ledger = new \Domain\Payments\Service\StatementCertificationLedger(
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        $d = $ledger->load($f->id)['definition'];
        foreach (['duplicate', 'asset', 'currency', 'converted', 'bank_amount'] as $bad) {
            $value = $d;
            if ($bad === 'duplicate') {
                $value['snapshot']['rows'][] = $value['snapshot']['rows'][0];
            } elseif ($bad === 'asset') {
                $value['snapshot']['rows'][0]['settlement']['asset_id'] = EntityId::generate()->value;
            } elseif ($bad === 'currency') {
                $value['snapshot']['rows'][0]['row']['currency'] = 'EUR';
            } elseif ($bad === 'converted') {
                $value['snapshot']['rows'][0]['row']['converted'] = true;
            } else {
                ++$value['payout']['amount_minor'];
            }
            try {
                \Domain\Payments\ValueObject\StatementCloseRules::definition($value);
                self::fail('Incompatible statement facts were certified.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
    public function testAnUnmatchedEntryBeyondTheDisplayedPageBlocksTheEntireStatement(): void
    {
        $f = $this->fixture(false);
        $s = $f->statement->f->g->sis;
        $p = $f->statement->store->load($f->working, $s->access->actor);
        for ($n = 0; $n < 20; ++$n) {
            $source = array_replace($f->statement->f->source, ['kind' => 'provider_fee',
                'transaction_id' => 'txn_fictional_cost_' . $n, 'source_id' => null,
                'gross_minor' => -1, 'fee_minor' => 0, 'net_minor' => -1, 'payment_id' => null, 'intent' => null]);
            $f->statement->f->provider->items[] = $source;
            $row = array_intersect_key($source, array_flip(['transaction_id', 'source_id', 'currency',
                'gross_minor', 'fee_minor', 'net_minor', 'created_on', 'available_on']));
            $p['rows'][] = $row + ['type' => 'stripe_fee', 'converted' => false];
        }
        $p['checked'] = 21;
        $p['net_minor'] = $p['payout']['amount_minor'] = 11980;
        $f->statement->store->save($p, $p['version']);
        $f->settle();
        for ($n = 0; $n < 19; ++$n) {
            $r = $f->statement->f->service->inspect(
                $f->statement->f->g->connection,
                'transaction',
                'txn_fictional_cost_' . $n
            );
            $r = $f->statement->f->service->review(
                $r['source_token'],
                $f->statement->f->input(),
                'Fictional separately verified processing cost.'
            );
            $f->statement->f->service->confirm($r['review_token']);
        }
        $view = $f->statement->service->show($f->working);
        self::assertSame(20, $view['next_offset']);
        self::assertSame(
            ['matched'],
            array_values(array_unique(array_column(array_column($view['items'], 'match'), 'state')))
        );
        self::assertSame('matched', $view['bank_match']['state']);
        $this->expectException(\InvalidArgumentException::class);
        $f->save();
    }
}
