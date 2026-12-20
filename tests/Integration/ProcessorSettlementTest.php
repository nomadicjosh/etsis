<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\SettlementFixture;

final class ProcessorSettlementTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SettlementFixture.php";
    }
    public function testAuthenticPaymentFeePostsSeparatelyWithoutChangingTheStudentReceipt(): void
    {
        $f = new SettlementFixture();
        $s = $f->g->sis;
        $before = $s->accounts
            ->get(new AccountId($f->account->value))
            ->entries();
        $r = $f->review();
        $result = $f->service->confirm($r["review_token"]);
        self::assertSame(
            $f->sorted([$f->expense->value => 345, $f->g->bank->value => -345]),
            $f->lines($result["journal_id"]),
        );
        self::assertSame(
            $before,
            $s->accounts->get(new AccountId($f->account->value))->entries(),
        );
        self::assertCount(1, $s->sql->rows("sis_processor_settlements"));
        $events = $s->sql->rows("sis_history_events");
        self::assertSame($result, $f->service->confirm($r["review_token"]));
        self::assertSame($events, $s->sql->rows("sis_history_events"));
    }
    public function testBankPayoutAndProviderFeeCreditUseTheirActualSignedAmounts(): void
    {
        $f = new SettlementFixture();
        $s = array_replace($f->source, [
            "kind" => "payout",
            "transaction_id" => "txn_payout",
            "source_id" => "po_fictional",
            "payment_id" => null,
            "intent" => null,
            "payout_id" => "po_fictional",
            "payout_minor" => 12000,
            "gross_minor" => -12000,
            "fee_minor" => 25,
            "net_minor" => -12025,
        ]);
        $f->provider->items[] = $s;
        $i = $f->service->inspect($f->g->connection, "payout", "po_fictional");
        $r = $f->service->review(
            $i["source_token"],
            $f->input(),
            "Fictional payout matched to a bank entry.",
        );
        $result = $f->service->confirm($r["review_token"]);
        self::assertSame(
            $f->sorted([
                $f->expense->value => 25,
                $f->bank->value => 12000,
                $f->g->bank->value => -12025,
            ]),
            $f->lines($result["journal_id"]),
        );
        $credit = array_replace($s, [
            "kind" => "provider_fee",
            "transaction_id" => "txn_credit",
            "source_id" => null,
            "payout_id" => null,
            "payout_minor" => 0,
            "gross_minor" => 50,
            "fee_minor" => 0,
            "net_minor" => 50,
        ]);
        $f->provider->items[] = $credit;
        $i = $f->service->inspect(
            $f->g->connection,
            "transaction",
            "txn_credit",
        );
        $r = $f->service->review(
            $i["source_token"],
            $f->input(),
            "Fictional actual processor fee credit.",
        );
        $result = $f->service->confirm($r["review_token"]);
        self::assertSame(
            $f->sorted([$f->expense->value => -50, $f->g->bank->value => 50]),
            $f->lines($result["journal_id"]),
        );
    }
    public function testProviderChangesAfterReviewCannotPostAStalePayout(): void
    {
        $f = new SettlementFixture();
        $r = $f->review();
        $before = $f->g->sis->sql->rows("sis_history_events");
        $f->provider->items[0]["fee_minor"]++;
        $this->expectException(ConcurrentModificationException::class);
        try {
            $f->service->confirm($r["review_token"]);
        } finally {
            self::assertSame(
                $before,
                $f->g->sis->sql->rows("sis_history_events"),
            );
        }
    }
    public function testReasonedCorrectionPreservesOriginalAndPostsAnOffset(): void
    {
        $f = new SettlementFixture();
        $r = $f->review();
        $original = $f->service->confirm($r["review_token"]);
        $correction = $f->service->reviewCorrection(
            new EntityId($original["id"]),
            1,
            "2026-08-10",
            "Fictional correction of the earlier cost recognition.",
        );
        $result = $f->service->confirm($correction["review_token"]);
        self::assertSame(
            $f->sorted([$f->expense->value => -345, $f->g->bank->value => 345]),
            $f->lines($result["journal_id"]),
        );
        self::assertSame(
            $f->sorted([$f->expense->value => 345, $f->g->bank->value => -345]),
            $f->lines($original["journal_id"]),
        );
        self::assertSame($original, $f->service->confirm($r["review_token"]));
    }
    public function testConfirmedReadReturnsTheRecordedResultAndRecordsNothing(): void
    {
        $f = new SettlementFixture();
        $s = $f->g->sis;
        $r = $f->review();
        try {
            $f->service->confirmed($r["review_token"]);
            self::fail("An unconfirmed settlement review produced a result.");
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $original = $f->service->confirm($r["review_token"]);
        $correction = $f->service->reviewCorrection(
            new EntityId($original["id"]),
            1,
            "2026-08-10",
            "Fictional correction of the earlier cost recognition.",
        );
        $corrected = $f->service->confirm($correction["review_token"]);
        $tables = [
            "sis_history_events",
            "sis_history_operations",
            "sis_audit",
            "sis_processor_settlements",
            "sis_journals",
        ];
        $before = array_map(static fn(string $table): array => $s->sql->rows($table), $tables);
        self::assertSame($original, $f->service->confirmed($r["review_token"]));
        self::assertSame($corrected, $f->service->confirmed($correction["review_token"]));
        self::assertSame($before, array_map(static fn(string $table): array => $s->sql->rows($table), $tables));
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->service->confirmed($r["review_token"]);
    }
    public function testOriginalClearingAndDuplicateIdentitySurviveConnectionChanges(): void
    {
        $f = new SettlementFixture();
        $f->g->save(
            "connection",
            array_replace($f->g->input, [
                "id" => $f->g->connection->value,
                "version" => 1,
                "asset_id" => $f->g->other->value,
            ]),
        );
        $r = $f->review();
        self::assertSame($f->g->bank->value, $r["definition"]["asset"]["id"]);
        $result = $f->service->confirm($r["review_token"]);
        $copy = $f->g->save(
            "connection",
            array_replace($f->g->input, [
                "name" => "Fictional second connection",
            ]),
        );
        $seen = $f->service->inspect(
            new EntityId($copy["id"]),
            "transaction",
            "txn_fictional",
        );
        self::assertSame($result["id"], $seen["id"]);
        self::assertSame($result["id"], $seen["existing"]["id"]);
        $before = $f->g->sis->sql->rows("sis_history_events");
        try {
            $f->service->review(
                $seen["source_token"],
                $f->input(),
                "Fictional duplicate prevention review.",
            );
            self::fail(
                "A second connection imported the same transaction twice.",
            );
        } catch (ConcurrentModificationException) {
            self::assertSame(
                $before,
                $f->g->sis->sql->rows("sis_history_events"),
            );
        }
    }
    public function testZeroCostRecordsVerificationWithoutInventingMoney(): void
    {
        $f = new SettlementFixture();
        $f->provider->items[0]["fee_minor"] = 0;
        $f->provider->items[0]["net_minor"] = 12345;
        $before = $f->g->sis->sql->rows("sis_journals");
        $r = $f->review();
        $result = $f->service->confirm($r["review_token"]);
        self::assertNull($result["journal_id"]);
        self::assertSame($before, $f->g->sis->sql->rows("sis_journals"));
    }
    public function testExpiredReviewsAndRequiredAuditFailuresLeaveNoPartialSourceOrJournal(): void
    {
        $f = new SettlementFixture();
        $r = $f->review();
        $f->g->sis->clock->time = $f->g->sis->clock->time->modify(
            "+21 minutes",
        );
        try {
            $f->service->confirm($r["review_token"]);
            self::fail("An expired review posted.");
        } catch (ConcurrentModificationException) {
            self::assertSame(
                [],
                $f->g->sis->sql->rows("sis_processor_settlements"),
            );
        }
        $r = $f->review();
        $audit = new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                throw new \RuntimeException("Fictional audit unavailable.");
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $f->g->sis->sql->rows("sis_history_events");
        try {
            $f->make($audit)->confirm($r["review_token"]);
            self::fail("An unaudited source and journal survived.");
        } catch (\RuntimeException) {
            self::assertSame(
                $before,
                $f->g->sis->sql->rows("sis_history_events"),
            );
            self::assertSame(
                [],
                $f->g->sis->sql->rows("sis_processor_settlements"),
            );
        }
        self::assertSame(
            "reconcile",
            $f->service->confirm($r["review_token"])["action"],
        );
    }
    public function testCurrentDutiesApplyToAcceptedRetries(): void
    {
        $f = new SettlementFixture();
        $r = $f->review();
        $f->service->confirm($r["review_token"]);
        $p = $f->g->sis->sql->one("sis_access_permissions", [
            "name" => \Domain\Payments\Service\SettlementService::MANAGE,
        ]);
        $f->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $f->g->sis->access->actor,
            new EntityId($p["id"]),
            false,
        );
        $before = $f->g->sis->sql->rows("sis_history_events");
        $this->expectException(
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        try {
            $f->service->confirm($r["review_token"]);
        } finally {
            self::assertSame(
                $before,
                $f->g->sis->sql->rows("sis_history_events"),
            );
        }
    }
    public function testCorrectionCanBeFollowedByAnExplicitReplacementWithoutDuplicateMoney(): void
    {
        $f = new SettlementFixture();
        $r = $f->review();
        $first = $f->service->confirm($r["review_token"]);
        $c = $f->service->reviewCorrection(
            new EntityId($first["id"]),
            1,
            "2026-08-10",
            "Fictional reviewed offset before replacement.",
        );
        $f->service->confirm($c["review_token"]);
        $i = $f->service->inspect(
            $f->g->connection,
            "transaction",
            "txn_fictional",
        );
        $input = $f->input();
        $other = $f->g->ledger->addAccount(
            "COST.2",
            "Fictional corrected expense account",
            "USD",
            "expense",
        );
        $input["expense_id"] = $other->value;
        $r2 = $f->service->review(
            $i["source_token"],
            $input,
            "Fictional replacement with the corrected expense classification.",
        );
        $replacement = $f->service->confirm($r2["review_token"]);
        self::assertSame($first["id"], $replacement["id"]);
        self::assertSame(
            3,
            $f->service->show(new EntityId($first["id"]))["version"],
        );
        self::assertSame(
            $f->sorted([$other->value => 345, $f->g->bank->value => -345]),
            $f->lines($replacement["journal_id"]),
        );
        self::assertSame($first, $f->service->confirm($r["review_token"]));
    }
    public function testPeriodVerificationIncludesSettlementSourcesAndClosureBlocksNewPosting(): void
    {
        $f = new SettlementFixture();
        $r = $f->review();
        $original = $f->service->confirm($r["review_token"]);
        $service = $f->g->sis->studentLedger();
        $overview = $service->overview("USD");
        $period = new EntityId($overview["periods"][0]["id"]);
        $scan = $service->reconcile($period);
        self::assertTrue($scan["done"]);
        $close = $service->reviewClosing(
            $period,
            false,
            $scan["continuation"],
            "Fictional verified period closure.",
        );
        $service->confirm($close["review_token"]);
        self::assertSame($original, $f->service->confirm($r["review_token"]));
        $this->expectException(
            \Domain\Finance\Exception\AccountingControlException::class,
        );
        $f->service->reviewCorrection(
            new EntityId($original["id"]),
            1,
            "2026-08-10",
            "Fictional offset must use an open accounting period.",
        );
    }
    public function testAnUnrelatedOrUnpostedReceiptCannotSupplyAProcessingFee(): void
    {
        $f = new SettlementFixture();
        $f->provider->items[0]["intent"] = "pi_unrelated";
        $before = $f->g->sis->sql->rows("sis_history_events");
        $this->expectException(\DomainException::class);
        try {
            $f->review();
        } finally {
            self::assertSame(
                $before,
                $f->g->sis->sql->rows("sis_history_events"),
            );
        }
    }
    public function testServiceFeeCostsRetainTheirReceiptWithoutChangingTheAssessmentOrMoney(): void
    {
        $f = new SettlementFixture();
        $g = $f->g;
        $s = $g->sis;
        $liability = $g->ledger->addAccount('UNEARN', 'Fictional unearned fees', 'USD', 'liability');
        $r = $s->studentLedger()->reviewServiceFees(
            'USD',
            ['cash' => $g->bank->value, 'liability' => $liability->value,
                'expense' => $f->expense->value, 'application' => $g->income->value,
                'transcript' => $g->income->value, 'recognition' => 'acceptance'],
            'Fictional service-fee accounting setup.'
        );
        $s->studentLedger()->confirm($r['review_token']);
        $student = $s->admissions->student($s->accounts->get(new AccountId($f->account->value))->studentId());
        $s->fees()->savePolicy('transcript', 0, 2500, 'USD', true);
        $fee = new EntityId($s->fees()->prepare(
            $student->personId,
            'transcript',
            ['student_id' => $student->id->value],
            'staff'
        )['fee_id']);
        $checkout = new \Domain\ServiceFee\Service\ServiceFeeCheckout(
            $s->fees(),
            new \Infrastructure\Persistence\Repository\SqlServiceFeeRepository($s->sql, $s->financeRecoveryCopies()),
            $g->campus->payments,
            $g->gateway,
            new \Domain\Portal\Service\HostedCheckout(
                $g->campus->payments,
                $g->gateway,
                $g->campus->cipher,
                $s->transactions,
                $s->clock,
                $g->campus->captureLedger($g->gateway)
            ),
            $s->admissions,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            $s->feeLedger(),
        );
        $checkout->checkout($fee);
        self::assertSame(1, $g->campus->worker($g->gateway)->run()['done']);
        $payment = $s->sql->rows('sis_portal_payments', ['fee_id' => $fee->value])[0];
        $source = array_replace($f->source, ['transaction_id' => 'txn_service_fee', 'source_id' => 'ch_fee',
            'payment_id' => $payment['id'], 'intent' => 'pi_test_' . $payment['id'],
            'gross_minor' => 2500, 'fee_minor' => 100, 'net_minor' => 2400]);
        $f->provider->items[] = $source;
        $before = $s->feeLedger()->load($fee)->state();
        $i = $f->service->inspect($g->connection, 'transaction', 'txn_service_fee');
        $r = $f->service->review($i['source_token'], $f->input(), 'Fictional confirmed transcript processing cost.');
        $result = $f->service->confirm($r['review_token']);
        self::assertSame(
            $f->sorted([$f->expense->value => 100, $g->bank->value => -100]),
            $f->lines($result['journal_id'])
        );
        self::assertSame($before, $s->feeLedger()->load($fee)->state());
    }
}
