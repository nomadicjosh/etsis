<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Service\TuitionLedger;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;
use Tests\Support\WorkflowRecoveryFixture;

final class TuitionRefundTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/PaymentGatewayFixture.php";
    }
    private function configured(array $options = [], ?\SisFixture $fixture = null): array
    {
        $g = new PaymentGatewayFixture(fixture: $fixture);
        $s = $g->sis;
        $student = $s->student();
        $r = $s->tuition()->reviewSchedule(
            null,
            0,
            "Fictional tuition",
            "USD",
            $g->income,
            [
                [
                    "from_milli" => 0,
                    "through_milli" => 999999,
                    "flat_minor" => 0,
                    "rate_minor" => 10000,
                    "rate_from_milli" => 0,
                ],
            ],
            "Approve fictional tuition.",
        );
        $schedule = new EntityId(
            $s->tuition()->confirm($r["review_token"])["id"],
        );
        $r = $s
            ->tuition()
            ->reviewAssignment(
                "term",
                $s->term,
                $schedule,
                0,
                "Assign fictional tuition.",
            );
        $s->tuition()->confirm($r["review_token"]);
        if (($options["term_fee"] ?? 0) > 0) {
            $db = $s->connection->queryBuilder();
            $rules = new \Domain\Finance\Service\TermBillingService(
                new \Infrastructure\Persistence\Repository\EventSourcedBillingRuleRepository(
                    $s->sql,
                    \EventStoreFixture::framework($db),
                    $s->transactions,
                    \EventStoreFixture::financialWriter($db),
                ),
                $s->access,
                $s->transactions,
                $s->audit,
                $s->financialCommands(),
            );
            $rules->define(
                EntityId::generate(),
                $s->term,
                null,
                "Fictional flat term fee",
                "fee",
                new \Domain\Finance\ValueObject\Money($options["term_fee"], "USD"),
                "Approve fictional flat term fee.",
            );
        }
        $r = $s->refunds()->reviewPolicy(
            null,
            0,
            [
                "name" => "Fictional refund policy",
                "periods" => [["through_day" => 20, "basis_points" => $options["basis_points"] ?? 5000]],
                "sources" => array_merge(
                    ["term_tuition", "section_fee", "credit_fee"],
                    ($options["include_term_fee"] ?? false) ? ["term_fee"] : [],
                ),
            ],
            "Approve fictional refund periods.",
        );
        $policy = new EntityId(
            $s->refunds()->confirm($r["review_token"])["id"],
        );
        $r = $s
            ->refunds()
            ->reviewAssignment(
                "schedule",
                $schedule,
                "policy",
                $policy,
                0,
                "Set fictional schedule refund policy.",
            );
        $s->refunds()->confirm($r["review_token"]);
        $a = $s->section(fee: 1000);
        $b = $s->section(fee: 1000);
        $enrollment = $s->service->register($student->id, $a->id, true);
        $s->service->register($student->id, $b->id, true);
        $bill = TuitionLedger::billId($student->id, $s->term);
        $detail = $s->tuition()->bill($bill);
        $r = $s->tuition()->reviewInvoice(
            $bill,
            $detail["version"],
            array_map(
                static fn(array $l): array => [
                    "key" => $l["key"],
                    "minor" => $l["source"] === "term_fee"
                        ? ($options["invoiced_term_fee"] ?? $l["minor"]) : $l["minor"],
                ],
                $detail["lines"],
            ),
            "2026-08-31",
            "Issue fictional tuition.",
        );
        $invoice = $s->tuition()->confirm($r["review_token"]);
        $s->legacyGrade(
            new \Domain\Gradebook\GradeDefinition(
                EntityId::generate(),
                "W",
                0,
                false,
                false,
            ),
        );
        $s->clock->time = new \DateTimeImmutable("2026-08-20T12:00:00-07:00");
        return [
            $g,
            $student,
            $a,
            $b,
            $bill,
            $enrollment,
            $policy,
            $schedule,
            $invoice,
        ];
    }

    public function testRefundPublicationReceiptPreservesPolicyAndSeparateAccountOverride(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new WorkflowRecoveryFixture();
        try {
            $this->verifyPublicationReceipts($this->configured(fixture: $workflow->sis));
        } finally {
            $workflow->close();
        }
    }

    private function verifyPublicationReceipts(array $fixture): void
    {
        [$g, $student, , , $bill, , $policyId, $schedule, $invoice] = $fixture;
        $s = $g->sis;
        $refunds = $s->refunds();
        $policy = $refunds->policy($policyId);
        $first = $refunds->reviewPolicy(
            $policyId,
            $policy['version'],
            ['name' => 'Fictional earlier policy'] + $policy['definition'],
            'Fictional earlier reviewed refund policy.'
        );
        $refunds->confirm($first['review_token']);
        $operation = new EntityId($first['operation_id']);
        $later = $refunds->reviewPolicy(
            $policyId,
            $policy['version'] + 1,
            ['name' => 'Fictional later policy'] + $policy['definition'],
            'Fictional newer reviewed refund policy.'
        );
        $refunds->confirm($later['review_token']);
        $saved = $refunds->settingReceipt($operation);
        self::assertSame('Fictional earlier policy', $saved['definition']['name']);
        self::assertSame('Fictional later policy', $saved['current']['definition']['name']);
        self::assertArrayNotHasKey('reason', $saved);
        self::assertSame($policyId->value, $refunds->confirm($first['review_token'])['id']);

        $ledger = $s->financialEvents();
        $account = new EntityId($s->tuition()->invoice(new EntityId($invoice['id']))['account_id']);
        $manual = $refunds->reviewAssignment('account', $account, 'manual', null, 0, 'Fictional manual override.');
        $refunds->confirm($manual['review_token']);
        $ref = new EntityId($manual['operation_id']);
        $inherit = $refunds->reviewAssignment('account', $account, 'inherit', null, 1, 'Fictional default restored.');
        $refunds->confirm($inherit['review_token']);
        $receipt = $refunds->settingReceipt($ref, 'account', $account);
        self::assertSame($student->id->value, $receipt['student_id']);
        self::assertSame($student->personId->value, $receipt['person_id']);
        self::assertSame($bill->value, $receipt['bill_id']);
        self::assertSame('manual', $receipt['definition']['mode']);
        self::assertSame('inherit', $receipt['current']['definition']['mode']);
        self::assertNull($refunds->settingReceipt($ref, 'schedule', $schedule));
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($s->access->actor, 'tuition.refund_setting_receipt_read', new EntityId($receipt['id']))
            ->willReturnCallback(static function () use ($s, $ref): void {
                $s->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid policy assignment receipt'],
                    ['id' => $ref->value]
                );
            });
        try {
            $s->refunds($audit)->settingReceipt($ref, 'account', $account);
            self::fail('An invalid original refund policy was disclosed.');
        } catch (CorruptHistoryException) {
            self::assertSame($receipt, $refunds->settingReceipt($ref, 'account', $account));
            self::assertSame($ledger, $s->financialEvents());
        }
    }

    public function testFlatTermFeeUsesDiscountedOriginalInvoiceCreditsAndOnlyApprovalPostsTheCredit(): void
    {
        [$g, $student, $a, , $bill, , , , $issued] = $this->configured([
            "term_fee" => 2000,
            "invoiced_term_fee" => 1001,
            "include_term_fee" => true,
        ]);
        $s = $g->sis;
        $invoiceId = new EntityId($issued["id"]);
        $invoice = $s->tuition()->invoice($invoiceId);
        $s->service->register($student->id, $s->section(fee: 0)->id, true);
        $before = $s->sql->rows("sis_account_balances");
        $providerCalls = $g->client->calls;
        $withdrawal = $this->withdraw($s, $student->id, $a->id);
        $id = new EntityId($withdrawal['tuition_refund']['id']);
        $operation = new EntityId($withdrawal['operation_id']);
        $pending = $s->refunds()->ownerWithdrawal($operation);
        self::assertSame($id->value, $pending['id']);
        self::assertSame('pending', $pending['status']);
        self::assertNull($pending['decision_minor']);
        self::assertArrayNotHasKey('student_id', $pending);
        self::assertArrayNotHasKey('lines', $pending);
        $case = $s->refunds()->case($id);
        self::assertSame($student->id->value, $case['student_id']);
        self::assertSame($invoice['term_id'], $case['term_id']);
        $ownerCase = $s->refunds()->case($id, 'owner');
        self::assertArrayNotHasKey('student_id', $ownerCase);
        self::assertArrayNotHasKey('term_id', $ownerCase);
        $fee = array_find($case["lines"], static fn(array $l): bool => $l["name"] === "Fictional flat term fee");
        self::assertNotNull($fee);
        $retained = $s->tuitionLedger()->bill($bill)->state()["refunds"][$id->value];
        self::assertSame(1001, array_find(
            $retained["lines"],
            static fn(array $l): bool => $l["source_id"] === $fee["source_id"],
        )["original_minor"]);
        self::assertSame(501, $fee["eligible_minor"]);
        self::assertSame(251, $fee["minor"]);
        self::assertSame($before, $s->sql->rows("sis_account_balances"));
        $r = $this->reviewCredit($s, $id);
        $accepted = $s->refunds()->confirm($r["review_token"]);
        self::assertSame(47250, (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"]);
        self::assertSame($invoice, $s->tuition()->invoice($invoiceId));
        self::assertSame($accepted, $s->refunds()->confirm($r["review_token"]));
        self::assertSame("approved", $s->refunds()->case($id)["status"]);
        $decision = $s->refunds()->ownerWithdrawal($operation);
        self::assertSame('approved', $decision['status']);
        self::assertSame($pending['minor'], $decision['minor']);
        self::assertSame($s->refunds()->case($id)['decision_minor'], $decision['decision_minor']);
        $period = new EntityId($s->studentLedger()->overview("USD")["periods"][0]["id"]);
        self::assertTrue($s->studentLedger()->reconcile($period)["done"]);
        self::assertSame($providerCalls, $g->client->calls);
    }

    public function testEarlierPolicyDoesNotRefundFlatTermFeesUnlessExplicitlyRepublished(): void
    {
        [$g, $student, $a] = $this->configured(["term_fee" => 2000]);
        $s = $g->sis;
        $id = new EntityId($this->withdraw($s, $student->id, $a->id)["tuition_refund"]["id"]);
        self::assertSame(15500, array_sum(array_column($s->refunds()->case($id)["lines"], "minor")));
        self::assertNull(array_find(
            $s->refunds()->case($id)["lines"],
            static fn(array $l): bool => $l["name"] === "Fictional flat term fee",
        ));
    }

    public function testAcceptedTermFeeProposalRetainsItsPublicationAfterThePolicyExcludesTermFees(): void
    {
        [$g, $student, $a, , $bill, , $policy] = $this->configured([
            "term_fee" => 2000, "include_term_fee" => true,
        ]);
        $s = $g->sis;
        $id = new EntityId($this->withdraw($s, $student->id, $a->id)["tuition_refund"]["id"]);
        $original = $s->tuitionLedger()->bill($bill)->state()["refunds"][$id->value];
        $r = $s->refunds()->reviewPolicy($policy, 1, [
            "name" => "Fictional later tuition-only policy",
            "periods" => [["through_day" => 20, "basis_points" => 0]],
            "sources" => ["term_tuition"],
        ], "Exclude flat term fees from future withdrawals.");
        $s->refunds()->confirm($r["review_token"]);
        self::assertSame($original, $s->tuitionLedger()->bill($bill)->state()["refunds"][$id->value]);
        $r = $this->reviewCredit($s, $id);
        $s->refunds()->confirm($r["review_token"]);
        self::assertSame(16000, $s->refunds()->case($id)["decision_minor"]);
    }

    public function testEarlierManualTermFeeCreditOffsetsOnceWithoutConsumingAnotherCourseShare(): void
    {
        [$g, $student, $a, $b, $bill, , , , $issued] = $this->configured([
            "term_fee" => 2000, "include_term_fee" => true,
        ]);
        $s = $g->sis;
        $account = $s->accounts->get(new \Domain\Finance\ValueObject\AccountId(
            $s->tuition()->invoice(new EntityId($issued["id"]))["account_id"],
        ));
        $invoice = $s->tuitionLedger()->bill($bill)->state()["invoices"][$issued["id"]];
        $line = array_find($invoice["lines"], static fn(array $l): bool => $l["source"] === "term_fee");
        $source = \Domain\Tuition\ValueObject\InvoiceCharge::operation($issued["id"], $line);
        $account->creditCharge(
            $source,
            EntityId::generate(),
            new \Domain\Finance\ValueObject\Money(200, "USD"),
            $s->access->actor,
            \Domain\Finance\ValueObject\LedgerSchema::hash(["Fictional earlier term fee credit", $source->value]),
        );
        $s->saveAccount($account);
        foreach ([$a, $b] as $i => $section) {
            $id = new EntityId($this->withdraw($s, $student->id, $section->id)["tuition_refund"]["id"]);
            $fee = array_find(
                $s->tuitionLedger()->bill($bill)->state()["refunds"][$id->value]["lines"],
                static fn(array $l): bool => $l["source_id"] === $source->value,
            );
            $ownerLine = array_find(
                $s->refunds()->case($id, 'owner')['lines'],
                static fn(array $item): bool => $item['name'] === $fee['name'],
            );
            self::assertSame($fee['original_minor'] - $fee['credited_minor'], $ownerLine['available_minor']);
            self::assertSame($fee['offset_minor'], $ownerLine['offset_minor']);
            self::assertSame($fee['eligible_minor'], $ownerLine['eligible_minor']);
            self::assertSame($i === 0 ? 200 : 0, $fee["offset_minor"]);
            self::assertSame($i === 0 ? 300 : 500, $fee["minor"]);
            $r = $this->reviewCredit($s, $id);
            $s->refunds()->confirm($r["review_token"]);
        }
        self::assertSame(32000, (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"]);
    }

    public function testEarlyDropProposesSelectedFlatTermFeeButDoesNotRepeatReversedCourseFees(): void
    {
        [$g, $student, $a] = $this->configured(["term_fee" => 2000, "include_term_fee" => true]);
        $s = $g->sis;
        $s->clock->time = new \DateTimeImmutable("2026-08-10T12:00:00-07:00");
        $id = new EntityId($this->withdraw($s, $student->id, $a->id)["tuition_refund"]["id"]);
        $case = $s->refunds()->case($id);
        self::assertSame([15000, 500], array_column($case["lines"], "minor"));
        self::assertSame(63000, (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"]);
        $r = $this->reviewCredit($s, $id);
        $s->refunds()->confirm($r["review_token"]);
        self::assertSame(47500, (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"]);
    }

    public function testFullPercentageRoundedTermFeeSharesCannotOvercreditTheOriginalCharge(): void
    {
        [$g, $student, $a, $b, $bill] = $this->configured([
            "term_fee" => 1001, "include_term_fee" => true, "basis_points" => 10000,
        ]);
        $s = $g->sis;
        $ids = [];
        foreach ([$a, $b] as $section) {
            $ids[] = new EntityId($this->withdraw($s, $student->id, $section->id)["tuition_refund"]["id"]);
        }
        $fees = array_map(static fn(EntityId $id): array => array_find(
            $s->refunds()->case($id)["lines"],
            static fn(array $l): bool => $l["name"] === "Fictional flat term fee",
        ), $ids);
        self::assertSame([501, 501], array_column($fees, "eligible_minor"));
        self::assertSame([501, 500], array_column($fees, "minor"));
        $retained = $s->tuitionLedger()->bill($bill)->state()["refunds"];
        self::assertSame([0, 501], array_map(static fn(EntityId $id): int => array_find(
            $retained[$id->value]["lines"],
            static fn(array $l): bool => $l["name"] === "Fictional flat term fee",
        )["reserved_minor"], $ids));
        foreach (array_reverse($ids) as $id) {
            $r = $this->reviewCredit($s, $id);
            $s->refunds()->confirm($r["review_token"]);
        }
        self::assertSame(0, (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"]);
    }
    public function testWithdrawalCreatesPendingCreditAndOnlyFinanceAcceptancePostsOriginalChargeCredits(): void
    {
        [$g, $student, $a, , $bill] = $this->configured();
        $s = $g->sis;
        $before = $s->sql->rows("sis_account_balances");
        $r = $s->drops->review($student->id, $a->id);
        self::assertSame(15500, $r["tuition_refund"]["minor"]);
        $drop = $s->drops->commit(
            $student->id,
            $a->id,
            new EntityId($r["enrollment_id"]),
            $r["version"],
            new EntityId($r["operation_id"]),
            $r["revision"],
            $r["effective_on"],
        );
        self::assertSame($before, $s->sql->rows("sis_account_balances"));
        $id = new EntityId($drop["tuition_refund"]["id"]);
        $case = $s->refunds()->case($id);
        self::assertSame("pending", $case["status"]);
        self::assertSame([null, null], array_column($s->refunds()->case($id, 'owner')['lines'], 'approved_minor'));
        $r = $s->refunds()->reviewCase(
            $id,
            $case["version"],
            "approve",
            array_map(
                static fn(array $l): array => [
                    "source_id" => $l["source_id"],
                    "minor" => $l["minor"],
                ],
                $case["lines"],
            ),
            "Approve fictional refund credit.",
        );
        $operation = new EntityId($r['operation_id']);
        self::assertNull($s->refunds()->decisionReceipt($id, $operation));
        $result = $s->refunds()->confirm($r["review_token"]);
        $saved = $s->refunds()->decisionReceipt($id, $operation);
        self::assertSame('approved', $saved['status']);
        self::assertSame(
            array_column($r['definition']['lines'], 'minor', 'source_id'),
            array_column($saved['lines'], 'minor', 'source_id'),
        );
        self::assertArrayNotHasKey('reason', $saved);
        self::assertArrayNotHasKey('actor', $saved);
        self::assertNull($s->refunds()->decisionReceipt($id, EntityId::generate()));
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->with(
            $s->access->actor,
            'tuition.refund_decision_receipt_read',
            $id,
        )->willReturnCallback(static function () use ($s, $operation): void {
            $s->sql->update(
                'sis_history_operations',
                ['sealed_receipt' => 'fictional invalid tuition refund receipt'],
                ['id' => $operation->value],
            );
        });
        try {
            $s->refunds($audit)->decisionReceipt($id, $operation);
            self::fail('Lookup returned the refund decision after its protected receipt changed.');
        } catch (CorruptHistoryException) {
            self::assertSame($saved, $s->refunds()->decisionReceipt($id, $operation));
        }
        self::assertSame("approved", $s->refunds()->case($id)["status"]);
        $owner = $s->refunds()->case($id, 'owner');
        self::assertSame($owner['decision_minor'], array_sum(array_column($owner['lines'], 'approved_minor')));
        self::assertSame(array_column($case['lines'], 'minor'), array_column($owner['lines'], 'approved_minor'));
        self::assertSame(array_column($case['lines'], 'invoice_id'), array_column($owner['lines'], 'invoice_id'));
        foreach ($owner['lines'] as $line) {
            self::assertSame([
                'name', 'invoice_id', 'original_minor', 'eligible_minor', 'offset_minor',
                'available_minor', 'minor', 'approved_minor',
            ], array_keys($line));
            self::assertSame($line['original_minor'], $line['available_minor']);
            self::assertSame(0, $line['offset_minor']);
            self::assertSame(
                intdiv($line['eligible_minor'] * $owner['basis_points'] + 5000, 10000),
                $line['minor'],
            );
        }
        self::assertSame(
            46500,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
        self::assertSame($result, $s->refunds()->confirm($r["review_token"]));
        $period = new EntityId(
            $s->studentLedger()->overview("USD")["periods"][0]["id"],
        );
        self::assertTrue($s->studentLedger()->reconcile($period)["done"]);
    }

    public function testConfirmedReadReturnsTheConfirmReceiptAndRecordsNothing(): void
    {
        [$g, $student, $a] = $this->configured();
        $s = $g->sis;
        $drop = $this->withdraw($s, $student->id, $a->id);
        $id = new EntityId($drop["tuition_refund"]["id"]);
        $r = $this->reviewCredit($s, $id);
        $tables = fn(): array => [
            $s->sql->rows("sis_history_events"),
            $s->sql->rows("sis_history_operations"),
            $s->sql->rows("sis_audit"),
            $s->sql->rows("sis_journals"),
            $s->sql->rows("sis_account_balances"),
        ];
        $before = $tables();
        try {
            $s->refunds()->confirmed($r["review_token"]);
            self::fail("An unconfirmed refund review was read back.");
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertSame($before, $tables());
        }
        $result = $s->refunds()->confirm($r["review_token"]);
        $after = $tables();
        self::assertSame($result, $s->refunds()->confirmed($r["review_token"]));
        self::assertSame($after, $tables());
        $policy = $s->refunds()->reviewPolicy(
            null,
            0,
            [
                "name" => "Fictional second refund policy",
                "periods" => [["through_day" => 10, "basis_points" => 2500]],
                "sources" => ["term_tuition"],
            ],
            "Approve a second fictional refund policy.",
        );
        $saved = $s->refunds()->confirm($policy["review_token"]);
        $after = $tables();
        self::assertSame($saved, $s->refunds()->confirmed($policy["review_token"]));
        self::assertSame($after, $tables());
        $s->access->actor = $s->user();
        try {
            $s->refunds()->confirmed($r["review_token"]);
            self::fail("Another staff member read back a confirmed refund review.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertSame($after, $tables());
        }
    }

    private function withdraw(
        \SisFixture $s,
        EntityId $student,
        EntityId $section,
    ): array {
        $r = $s->drops->review($student, $section);
        return $s->drops->commit(
            $student,
            $section,
            new EntityId($r["enrollment_id"]),
            $r["version"],
            new EntityId($r["operation_id"]),
            $r["revision"],
            $r["effective_on"],
        );
    }
    private function reviewCredit(
        \SisFixture $s,
        EntityId $id,
        string $action = "approve",
        ?int $amount = null,
    ): array {
        $case = $s->refunds()->case($id);
        return $s->refunds()->reviewCase(
            $id,
            $case["version"],
            $action,
            array_map(
                static fn(array $l): array => [
                    "source_id" => $l["source_id"],
                    "minor" =>
                        $action === "decline" ? 0 : $amount ?? $l["minor"],
                ],
                $case["lines"],
            ),
            "Review fictional refund credit.",
        );
    }
    public function testAcceptedPendingCreditKeepsItsPolicyAndDeclineReleasesReinstatementGuard(): void
    {
        [$g, $student, $a, , , $enrollment, $policy] = $this->configured();
        $s = $g->sis;
        $drop = $this->withdraw($s, $student->id, $a->id);
        $id = new EntityId($drop["tuition_refund"]["id"]);
        $r = $s->refunds()->reviewPolicy(
            $policy,
            1,
            [
                "name" => "Fictional later policy",
                "periods" => [["through_day" => 50, "basis_points" => 0]],
                "sources" => ["term_tuition"],
            ],
            "Publish fictional later refund policy.",
        );
        $s->refunds()->confirm($r["review_token"]);
        self::assertSame(
            "Fictional refund policy",
            $s->refunds()->case($id)["policy_name"],
        );
        self::assertTrue(
            $s->registrationBilling->hasWithdrawalCredits(
                $student->id,
                $s->term,
                $enrollment->id,
                new \Domain\Shared\EventSourcing\HistoryReadBudget(),
            ),
        );
        $r = $this->reviewCredit($s, $id, "decline");
        $s->refunds()->confirm($r["review_token"]);
        self::assertSame("declined", $s->refunds()->case($id)["status"]);
        $saved = $s->refunds()->decisionReceipt($id, new EntityId($r['operation_id']));
        self::assertSame('declined', $saved['status']);
        self::assertSame(0, array_sum(array_column($saved['lines'], 'minor')));
        self::assertFalse(
            $s->registrationBilling->hasWithdrawalCredits(
                $student->id,
                $s->term,
                $enrollment->id,
                new \Domain\Shared\EventSourcing\HistoryReadBudget(),
            ),
        );
        self::assertSame(
            62000,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
    }
    public function testEarlyDropReversesCourseFeeAndOnlyProposesTuitionUnderTheExplicitPolicy(): void
    {
        [$g, $student, $a] = $this->configured();
        $s = $g->sis;
        $s->clock->time = new \DateTimeImmutable("2026-08-10T12:00:00-07:00");
        $drop = $this->withdraw($s, $student->id, $a->id);
        self::assertSame(15000, $drop["tuition_refund"]["minor"]);
        self::assertSame(
            61000,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
        $r = $this->reviewCredit(
            $s,
            new EntityId($drop["tuition_refund"]["id"]),
        );
        $s->refunds()->confirm($r["review_token"]);
        self::assertSame(
            46000,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
    }
    public function testMissingPeriodAndFailedAuditCannotPartiallyAcceptCredit(): void
    {
        [$g, $student, $a] = $this->configured(["term_fee" => 2000, "include_term_fee" => true]);
        $s = $g->sis;
        $id = new EntityId(
            $this->withdraw($s, $student->id, $a->id)["tuition_refund"]["id"],
        );
        $r = $this->reviewCredit($s, $id);
        $tables = [
            "sis_history_events",
            "sis_account_balances",
            "sis_journals",
            "sis_tuition_bills",
            "sis_tuition_refund_cases",
        ];
        $before = array_map($s->sql->rows(...), $tables);
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit
            ->method("record")
            ->willThrowException(
                new \RuntimeException("Fictional audit failure."),
            );
        try {
            $s->refunds($audit)->confirm($r["review_token"]);
            self::fail("Audit failure must roll back.");
        } catch (\RuntimeException $e) {
            self::assertSame("Fictional audit failure.", $e->getMessage());
        }
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
        $s->clock->time = new \DateTimeImmutable("2026-09-01T12:00:00-07:00");
        $r = $this->reviewCredit($s, $id);
        try {
            $s->refunds()->confirm($r["review_token"]);
            self::fail("Missing period must roll back.");
        } catch (\Domain\Finance\Exception\AccountingControlException) {
            self::assertTrue(true);
        }
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
    }
    public function testBothCourseWithdrawalsReserveOnlyOriginalInvoiceAmountsAndRetryDoesNotRepeat(): void
    {
        [$g, $student, $a, $b] = $this->configured();
        $s = $g->sis;
        $selection = new \Domain\Registration\ValueObject\RegistrationPlanSelection(
            $student->id,
            $a->id,
            $b->id,
        );
        $r = $s->drops->reviewPlan($selection, true);
        $result = $s->drops->commitPlan(
            $selection,
            new EntityId($r["operation_id"]),
            $r["revision"],
            $r["review_token"],
            true,
        );
        $cases = $s->refunds()->cases()["items"];
        self::assertCount(2, $cases);
        foreach ($cases as $case) {
            $review = $this->reviewCredit($s, new EntityId($case["id"]));
            $s->refunds()->confirm($review["review_token"]);
        }
        self::assertSame(
            31000,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
        self::assertSame(
            $result,
            $s->drops->commitPlan(
                $selection,
                new EntityId($r["operation_id"]),
                $r["revision"],
                $r["review_token"],
                true,
            ),
        );
        self::assertSame([], $s->refunds()->cases()["items"]);
    }
    public function testAccountManualOverrideAndExpiredPolicyPeriodsDoNotInventCredits(): void
    {
        [$g, $student, $a, , $bill, , , , $invoice] = $this->configured();
        $s = $g->sis;
        $account = new EntityId(
            $s->tuition()->invoice(new EntityId($invoice["id"]))["account_id"],
        );
        $r = $s
            ->refunds()
            ->reviewAssignment(
                "account",
                $account,
                "manual",
                null,
                0,
                "Use fictional manual handling.",
            );
        $s->refunds()->confirm($r["review_token"]);
        self::assertTrue(
            $s->drops->review($student->id, $a->id)["tuition_refund"]["manual"],
        );
        $r = $s
            ->refunds()
            ->reviewAssignment(
                "account",
                $account,
                "inherit",
                null,
                1,
                "Restore fictional default.",
            );
        $s->refunds()->confirm($r["review_token"]);
        $s->clock->time = new \DateTimeImmutable("2026-08-22T12:00:00-07:00");
        $drop = $this->withdraw($s, $student->id, $a->id);
        self::assertSame("not_due", $drop["tuition_refund"]["status"]);
        self::assertSame([], $s->refunds()->cases()["items"]);
        self::assertSame(
            62000,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
    }
    public function testOwnerReadsStayPrivateEvenForAnotherStaffOwnerAndNewReviewsExpire(): void
    {
        [$g, $student, $a] = $this->configured(["term_fee" => 2000, "include_term_fee" => true]);
        $s = $g->sis;
        $id = new EntityId(
            $this->withdraw($s, $student->id, $a->id)["tuition_refund"]["id"],
        );
        $owner = $s->refunds()->case($id, "owner");
        self::assertArrayNotHasKey("source_id", $owner["lines"][0]);
        $bill = new EntityId($owner['bill_id']);
        $summary = $s->refunds()->cases(bill: $bill, mode: 'owner')['items'][0];
        self::assertSame([
            'id', 'bill_id', 'status', 'student_label', 'currency', 'section_label', 'effective_on',
        ], array_keys($summary));
        $queue = $s->refunds()->cases()['items'][0];
        self::assertSame($id->value, $queue['id']);
        self::assertSame($student->id->value, $queue['student_id']);
        self::assertArrayNotHasKey('lines', $queue);
        self::assertArrayNotHasKey('decision_minor', $queue);
        $r = $this->reviewCredit($s, $id);
        $s->clock->time = $s->clock->time->modify("+21 minutes");
        try {
            $s->refunds()->confirm($r["review_token"]);
            self::fail("New review must expire.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        $s->access->actor = $s->user();
        $this->expectException(
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $s->refunds()->case($id, "owner");
    }

    public function testHiatusWithdrawalUsesTheSamePendingInvoicePolicyWithoutAutomaticAccountCredits(): void
    {
        [$g, $student, $a, $b] = $this->configured();
        $s = $g->sis;
        require_once dirname(__DIR__) . "/Support/HiatusFixture.php";
        $h = new \HiatusFixture($s);
        $workflow = $h->workflow();
        $dates = new \Domain\Shared\ValueObject\DateRange(
            new \DateTimeImmutable("2026-08-20"),
        );
        $r = $workflow->review(
            $student->id,
            \Domain\Student\Enum\HiatusCode::Withdrawal,
            $dates,
        );
        self::assertSame(15500, $r["courses"][0]["tuition_refund"]["minor"]);
        $hiatus = new \Domain\Student\StudentHiatus(
            new EntityId($r["operation_id"]),
            $student->id,
            \Domain\Student\Enum\HiatusCode::Withdrawal,
            $dates,
        );
        $impact = new \Domain\Student\ValueObject\HiatusImpact(
            true,
            $r["revision"],
            [],
            $a->id,
            $b->id,
        );
        $workflow->commit(
            $hiatus,
            "Fictional institutional withdrawal.",
            $impact,
            $r["review_token"],
        );
        self::assertCount(2, $s->refunds()->cases()["items"]);
        self::assertSame(
            62000,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
    }
    public function testInvoicePolicySupersedesOldCourseCreditAndAnAuditFailureRollsBackWithdrawalAndProposal(): void
    {
        [$g, $student, $a] = $this->configured(["term_fee" => 2000, "include_term_fee" => true]);
        $s = $g->sis;
        $s->publishDropPolicy(
            $s->term,
            -1,
            new \Domain\Registration\ValueObject\DropWindows([
                [
                    "through" => null,
                    "grade_code" => "W",
                    "credit_basis_points" => 7500,
                ],
            ]),
        );
        $r = $s->drops->review($student->id, $a->id);
        self::assertArrayNotHasKey("withdrawal_credit", $r);
        $tables = [
            "sis_history_events",
            "sis_enrollments",
            "sis_academic_credits",
            "sis_tuition_bills",
            "sis_tuition_refund_cases",
        ];
        $before = array_map($s->sql->rows(...), $tables);
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit
            ->method("record")
            ->willThrowException(
                new \RuntimeException("Fictional withdrawal audit failure."),
            );
        try {
            $s->dropService(audit: $audit)->commit(
                $student->id,
                $a->id,
                new EntityId($r["enrollment_id"]),
                $r["version"],
                new EntityId($r["operation_id"]),
                $r["revision"],
                $r["effective_on"],
            );
            self::fail(
                "Failed audit must roll back withdrawal and pending proposal.",
            );
        } catch (\RuntimeException $e) {
            self::assertSame(
                "Fictional withdrawal audit failure.",
                $e->getMessage(),
            );
        }
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
    }

    public function testAccountChangesInvalidateNewCreditReviewsAndOriginalAcceptedRetrySurvivesExpiry(): void
    {
        [$g, $student, $a, , , , , , $invoice] = $this->configured([
            "term_fee" => 2000, "include_term_fee" => true,
        ]);
        $s = $g->sis;
        $id = new EntityId(
            $this->withdraw($s, $student->id, $a->id)["tuition_refund"]["id"],
        );
        $r = $this->reviewCredit($s, $id);
        $account = $s->accounts->get(
            new \Domain\Finance\ValueObject\AccountId(
                $s->tuition()->invoice(new EntityId($invoice["id"]))[
                    "account_id"
                ],
            ),
        );
        $account->post(
            EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Payment,
            new \Domain\Finance\ValueObject\Money(1000, "USD"),
            $s->access->actor,
        );
        $s->saveAccount($account);
        try {
            $s->refunds()->confirm($r["review_token"]);
            self::fail("Changed account must require fresh review.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        $r = $this->reviewCredit($s, $id);
        $accepted = $s->refunds()->confirm($r["review_token"]);
        $events = $s->sql->rows("sis_history_events");
        $s->clock->time = $s->clock->time->modify("+21 minutes");
        self::assertSame($accepted, $s->refunds()->confirm($r["review_token"]));
        self::assertSame($events, $s->sql->rows("sis_history_events"));
        $s->access->staff = false;
        $s->access->grants = ["sis:finance:read", "sis:student:read"];
        $this->expectException(
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $s->refunds()->confirm($r["review_token"]);
    }

    public function testEarlierManualCreditsOffsetEntitlementOnceAcrossOriginalInvoiceShares(): void
    {
        [
            $g,
            $student,
            $a,
            $b,
            $bill,
            $enrollment,
            ,
            ,
            $invoice,
        ] = $this->configured();
        $s = $g->sis;
        $account = $s->accounts->get(
            new \Domain\Finance\ValueObject\AccountId(
                $s->tuition()->invoice(new EntityId($invoice["id"]))[
                    "account_id"
                ],
            ),
        );
        $original = $s->tuitionLedger()->bill($bill)->state()["invoices"][
        $invoice["id"]
        ];
        foreach ($original["lines"] as $line) {
            $minor =
            $line["source"] === "term_tuition"
            ? 3000
            : ($line["enrollment_id"] === $enrollment->id->value
                        ? 300
                        : 0);
            if ($minor === 0) {
                continue;
            }
            $source = \Domain\Tuition\ValueObject\InvoiceCharge::operation(
                $invoice["id"],
                $line,
            );
            $account->creditCharge(
                $source,
                EntityId::generate(),
                new \Domain\Finance\ValueObject\Money($minor, "USD"),
                $s->access->actor,
                \Domain\Finance\ValueObject\LedgerSchema::hash([
                    "fictional manual credit",
                    $source->value,
                ]),
            );
        }
        $s->saveAccount($account);
        $first = $this->withdraw($s, $student->id, $a->id);
        self::assertSame(12200, $first["tuition_refund"]["minor"]);
        $r = $this->reviewCredit(
            $s,
            new EntityId($first["tuition_refund"]["id"]),
        );
        $s->refunds()->confirm($r["review_token"]);
        $second = $this->withdraw($s, $student->id, $b->id);
        self::assertSame(15500, $second["tuition_refund"]["minor"]);
        $r = $this->reviewCredit(
            $s,
            new EntityId($second["tuition_refund"]["id"]),
        );
        $s->refunds()->confirm($r["review_token"]);
        self::assertSame(
            31000,
            (int) $s->sql->rows("sis_account_balances")[0]["balance_minor"],
        );
    }
}
