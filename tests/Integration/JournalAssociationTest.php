<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\JournalAssociationFixture;

final class JournalAssociationTest extends TestCase
{
    private function fixture(): JournalAssociationFixture
    {
        require_once dirname(__DIR__) . '/Support/JournalAssociationFixture.php';
        return new JournalAssociationFixture();
    }

    public function testExistingManualJournalCanBeAssociatedAndUnlinkedWithoutPostingOrReversingMoney(): void
    {
        $f = $this->fixture();
        $s = $f->f->g->sis;
        $before = [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')];
        $saved = $f->save();
        self::assertSame($f->journal->value, $saved['journal_id']);
        $r = $f->f->service->show(new EntityId($saved['id']));
        self::assertSame(1, $r['definition']['existing_journal']['link_version']);
        $review = $f->f->service->reviewCorrection(
            new EntityId($saved['id']),
            1,
            '2026-08-10',
            'Fictional unlink preserving the original accounting.'
        );
        self::assertSame([], $review['lines']);
        $f->f->service->confirm($review['review_token']);
        $j = $s->journalRepository()->get(new \Domain\Finance\ValueObject\JournalId($f->journal->value));
        self::assertFalse($j->isReversed());
        self::assertSame(1, $j->playhead());
        self::assertSame($before, [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')]);
        $again = $f->save();
        self::assertSame('reconcile', $again['action']);
        self::assertSame(
            3,
            $f->f->service->show(new EntityId($saved['id']))['definition']['existing_journal']['link_version']
        );
    }

    public function testAcceptedAssociationRetryRetainsItsOriginalReceiptWithoutAnotherProviderCallOrEvent(): void
    {
        $f = $this->fixture();
        $r = $f->review();
        $s = $f->f->g->sis;
        $saved = $f->f->service->confirm($r['review_token']);
        $before = $s->sql->rows('sis_history_events');
        $calls = $f->f->provider->calls;
        $s->clock->time = $s->clock->time->modify('+21 minutes');
        self::assertSame($saved, $f->f->service->confirm($r['review_token']));
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame($calls, $f->f->provider->calls);
    }
    public function testProviderCostsAndBankPayoutsUseTheirActualExistingJournalWithoutNewMoney(): void
    {
        foreach (['provider_fee', 'payout'] as $kind) {
            require_once dirname(__DIR__) . '/Support/JournalAssociationFixture.php';
            $f = new JournalAssociationFixture($kind);
            $s = $f->f->g->sis;
            $before = $s->sql->rows('sis_journals');
            $saved = $f->save();
            self::assertSame($f->journal->value, $saved['journal_id']);
            self::assertSame($before, $s->sql->rows('sis_journals'));
        }
    }

    public function testOneJournalCannotBeClaimedByCompetingItemsAndAnOldReviewCannotClaimAReleasedCycle(): void
    {
        $f = $this->fixture();
        $first = $f->review();
        $s = $f->f->g->sis;
        $source = array_replace($f->f->source, ['kind' => 'provider_fee', 'transaction_id' => 'txn_other',
            'source_id' => null, 'gross_minor' => -345, 'fee_minor' => 0, 'net_minor' => -345,
            'payment_id' => null, 'intent' => null]);
        $f->f->provider->items[] = $source;
        $inspect = $f->f->service->inspect($f->f->g->connection, 'transaction', 'txn_other');
        $reviewOther = fn(): array => $f->f->service->reviewAssociation(
            $inspect['source_token'],
            $f->f->input() + ['existing_confirmed' => true],
            'Fictional distinct provider cost.',
            $f->journal
        );
        $other = $reviewOther();
        $saved = $f->f->service->confirm($first['review_token']);
        $before = $s->sql->rows('sis_history_events');
        try {
            $f->f->service->confirm($other['review_token']);
            self::fail('A manual journal was claimed twice.');
        } catch (\InvalidArgumentException | \Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
        $r = $f->f->service->reviewCorrection(
            new EntityId($saved['id']),
            1,
            '2026-08-10',
            'Fictional release of the mistaken association.'
        );
        $f->f->service->confirm($r['review_token']);
        try {
            $f->f->service->confirm($other['review_token']);
            self::fail('An old claim accepted a different cycle.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        $new = $reviewOther();
        $target = $f->f->service->confirm($new['review_token']);
        self::assertNotSame($saved['id'], $target['id']);
        self::assertCount(2, $f->f->service->show(new EntityId($saved['id']))['history']);
    }

    public function testClosedAccountingPeriodsPermitAssociatingAndUnlinkingWithoutReopeningOrPosting(): void
    {
        $f = $this->fixture();
        $service = $f->f->g->sis->studentLedger();
        $period = new EntityId($service->overview('USD')['periods'][0]['id']);
        $scan = $service->reconcile($period);
        self::assertTrue($scan['done']);
        $r = $service->reviewClosing($period, false, $scan['continuation'], 'Fictional verified closure.');
        $service->confirm($r['review_token']);
        $saved = $f->save();
        $r = $f->f->service->reviewCorrection(
            new EntityId($saved['id']),
            1,
            '2026-08-10',
            'Fictional unlink without editing the closed period.'
        );
        $f->f->service->confirm($r['review_token']);
        self::assertTrue($service->overview('USD')['periods'][0]['definition']['closed']);
    }

    public function testReversedJournalBeforeAcceptanceIsRefusedAndLaterReversalFlagsTheAcceptedAssociation(): void
    {
        $f = $this->fixture();
        $r = $f->review();
        $s = $f->f->g->sis;
        $f->f->g->ledger->reverse(
            new \Domain\Finance\ValueObject\JournalId($f->journal->value),
            1,
            'Fictional manual journal correction.'
        );
        try {
            $f->f->service->confirm($r['review_token']);
            self::fail('A reversed manual journal was associated.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $s->sql->rows('sis_processor_settlements'));
        }
        $f = $this->fixture();
        $saved = $f->save();
        $f->f->g->ledger->reverse(
            new \Domain\Finance\ValueObject\JournalId($f->journal->value),
            1,
            'Fictional later manual journal correction.'
        );
        $record = $f->f->service->show(new EntityId($saved['id']));
        self::assertFalse($record['existing_journal_current']);
        $r = $f->f->service->reviewCorrection(
            new EntityId($saved['id']),
            1,
            '2026-08-10',
            'Fictional unlink after reversal.'
        );
        $f->f->service->confirm($r['review_token']);
        self::assertCount(2, $f->f->service->show(new EntityId($saved['id']))['history']);
    }

    public function testWrongLinesAutomaticJournalsAndCorruptJournalProjectionsFailClosed(): void
    {
        foreach (['lines', 'automatic', 'projection'] as $bad) {
            $f = $this->fixture();
            $s = $f->f->g->sis;
            if ($bad === 'lines') {
                $source = $f->f->provider->items[0];
                $source['fee_minor'] = 346;
                $source['net_minor'] = 11999;
                $f->f->provider->items[0] = $source;
            } elseif ($bad === 'automatic') {
                $normal = $f->f->service->confirm($f->f->review()['review_token']);
                $f->journal = new EntityId($normal['journal_id']);
                $r = $f->f->service->reviewCorrection(
                    new EntityId($normal['id']),
                    1,
                    '2026-08-10',
                    'Fictional normal offset before association test.'
                );
                $f->f->service->confirm($r['review_token']);
            } else {
                $s->sql->update(
                    'sis_journals',
                    ['reference' => 'FICTIONAL.WRONG.REFERENCE'],
                    ['id' => $f->journal->value]
                );
            }
            $before = $s->sql->rows('sis_history_events');
            try {
                $f->save();
                self::fail('An unqualified earlier journal was accepted.');
            } catch (\InvalidArgumentException | \Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
            }
        }
    }

    public function testRequiredFinalAuditAuthorityExpiryAndManualJournalFencesRollBackBothStreams(): void
    {
        foreach (['audit', 'authority', 'expiry', 'journal'] as $failure) {
            $f = $this->fixture();
            $s = $f->f->g->sis;
            $r = $f->review();
            $audit = new class ($f, $failure) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private JournalAssociationFixture $f, private string $failure)
                {
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'payment.settlement_reconcile') {
                        return;
                    }
                    $s = $this->f->f->g->sis;
                    if ($this->failure === 'audit') {
                        throw new \RuntimeException('Fictional required association audit failed.');
                    }
                    if ($this->failure === 'authority') {
                        $s->sql->execute('DELETE FROM sis_access_user_permissions WHERE user_id = ?', [$actor->value]);
                    } elseif ($this->failure === 'expiry') {
                        $s->clock->time = $s->clock->time->modify('+21 minutes');
                    } else {
                        $this->f->f->g->ledger->reverse(
                            new \Domain\Finance\ValueObject\JournalId($this->f->journal->value),
                            1,
                            'Fictional intervening original journal correction.'
                        );
                    }
                }
            };
            $service = $f->f->make($audit);
            $before = $s->sql->rows('sis_history_events');
            try {
                $service->confirm($r['review_token']);
                self::fail('An invalid final association boundary committed.');
            } catch (
                \RuntimeException | \Domain\Shared\Exception\AccessDeniedException |
                \Domain\Shared\Exception\ConcurrentModificationException | \InvalidArgumentException
            ) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertSame([], $s->sql->rows('sis_processor_settlements'));
            }
        }
    }

    public function testWholeStatementCertificationUsesAssociatedManualJournalsAndDetectsTheirUnlinking(): void
    {
        require_once dirname(__DIR__) . '/Support/StatementCertificationFixture.php';
        $c = new \Tests\Support\StatementCertificationFixture(false);
        $f = $c->statement->f;
        $s = $f->g->sis;
        $payout = array_replace($f->source, ['kind' => 'payout', 'transaction_id' => 'txn_payout',
            'source_id' => 'po_fictional', 'gross_minor' => -12000, 'fee_minor' => 0, 'net_minor' => -12000,
            'payment_id' => null, 'intent' => null, 'payout_id' => 'po_fictional', 'payout_minor' => 12000]);
        $f->provider->items[] = $payout;
        $ids = [];
        foreach ([$f->source, $payout] as $n => $source) {
            $manual = EntityId::generate();
            $d = ['source' => $source, 'asset' => ['id' => $f->g->bank->value],
                'expense' => $n === 0 ? ['id' => $f->expense->value] : null,
                'bank' => $n === 1 ? ['id' => $f->bank->value] : null, 'action' => 'reconcile'];
            $f->g->ledger->post(
                $manual,
                'FICTIONAL.MANUAL.' . $n,
                new \DateTimeImmutable('2026-08-10'),
                \Domain\Payments\ValueObject\SettlementSchema::lines($d),
                'Fictional actual earlier accounting.'
            );
            $r = $f->service->inspect(
                $f->g->connection,
                $n === 0 ? 'transaction' : 'payout',
                $n === 0 ? 'txn_fictional' : 'po_fictional'
            );
            $r = $f->service->reviewAssociation(
                $r['source_token'],
                $f->input() + ['existing_confirmed' => true],
                'Fictional known earlier statement accounting.',
                $manual
            );
            $ids[] = $f->service->confirm($r['review_token'])['id'];
        }
        $money = $s->sql->rows('sis_journals');
        $c->save();
        self::assertTrue($c->service->show($c->id)['source_current']);
        $r = $f->service->reviewCorrection(
            new EntityId($ids[0]),
            1,
            '2026-08-10',
            'Fictional mistaken source association.'
        );
        $f->service->confirm($r['review_token']);
        self::assertFalse($c->service->show($c->id)['source_current']);
        self::assertSame($money, $s->sql->rows('sis_journals'));
    }

    public function testNoAssociationAttestationAndLostSqlDutiesCannotAcceptAnEarlierJournal(): void
    {
        $f = $this->fixture();
        $r = $f->f->service->inspect($f->f->g->connection, 'transaction', 'txn_fictional');
        try {
            $f->f->service->reviewAssociation(
                $r['source_token'],
                $f->f->input(),
                'Fictional missing earlier-journal review.',
                $f->journal
            );
            self::fail('An earlier journal was associated without explicit review.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        foreach (['sis:payments:reconcile', 'sis:finance:read', 'sis:finance:ledger'] as $duty) {
            $f = $this->fixture();
            $r = $f->review();
            $s = $f->f->g->sis;
            $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $f->f->g->roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission['id']),
                false
            );
            try {
                $f->f->service->confirm($r['review_token']);
                self::fail('Revoked duties associated a journal.');
            } catch (\Domain\Shared\Exception\AccessDeniedException) {
                self::assertSame([], $s->sql->rows('sis_processor_settlements'));
            }
        }
    }
}
