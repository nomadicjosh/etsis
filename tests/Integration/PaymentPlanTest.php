<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Service\TuitionLedger;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;
use Tests\Support\PaymentPlanRecoverySetup;
use Tests\Support\WorkflowRecoveryFixture;

final class PaymentPlanTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/PaymentGatewayFixture.php";
    }
    private function configured(): array
    {
        require_once dirname(__DIR__) . '/Support/PaymentPlanRecoverySetup.php';
        return \Tests\Support\PaymentPlanRecoverySetup::prepare();
    }
    private function activate(array $f): array
    {
        $service = $f["s"]->paymentPlans();
        $q = $service->quote($f["bill"], "default", null);
        $r = $service->reviewPlan(
            $f["bill"],
            $q["version"],
            "default",
            null,
            $q["definition"]["installments"],
            "Fictional reviewed arrangement.",
        );
        $service->confirm($r["review_token"]);
        return $r;
    }

    public function testPaymentPlanPublicationReceiptSurvivesLaterTemplateAndScheduleChanges(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentPlanRecoverySetup.php';
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new WorkflowRecoveryFixture();
        try {
            $this->verifySettingReceipts(PaymentPlanRecoverySetup::prepare($workflow->sis));
        } finally {
            $workflow->close();
        }
    }

    private function verifySettingReceipts(array $f): void
    {
        $sis = $f['s'];
        $service = $sis->paymentPlans();
        $template = $service->template($f['template']);
        $original = $service->reviewTemplate(
            $f['template'],
            $template['version'],
            ['name' => 'Fictional earlier plan'] + $template['definition'],
            'Fictional earlier definition.'
        );
        $service->confirm($original['review_token']);
        $later = $service->reviewTemplate(
            $f['template'],
            $template['version'] + 1,
            ['name' => 'Fictional later plan'] + $template['definition'],
            'Fictional later definition.'
        );
        $service->confirm($later['review_token']);
        $ref = new EntityId($original['operation_id']);
        $saved = $service->settingReceipt($ref);
        self::assertSame('Fictional earlier plan', $saved['definition']['name']);
        self::assertSame('Fictional later plan', $saved['current']['definition']['name']);
        self::assertSame($saved['version'] + 1, $saved['current']['version']);
        self::assertArrayNotHasKey('reason', $saved);
        self::assertSame($f['template']->value, $service->confirm($original['review_token'])['id']);

        $schedule = $f['schedule'];
        $assignment = $service->assignment($schedule);
        $clear = $service->reviewAssignment($schedule, null, $assignment['record']['version'], 'Fictional clear.');
        $service->confirm($clear['review_token']);
        $assign = $service->reviewAssignment(
            $schedule,
            $f['template'],
            $assignment['record']['version'] + 1,
            'Fictional restored default.'
        );
        $service->confirm($assign['review_token']);
        $assignmentRef = new EntityId($clear['operation_id']);
        $receipt = $service->settingReceipt($assignmentRef, $schedule);
        self::assertNull($receipt['definition']['template_id']);
        self::assertSame($f['template']->value, $receipt['current']['definition']['template_id']);
        self::assertNull($service->settingReceipt($assignmentRef));
        self::assertNull($service->settingReceipt($assignmentRef, EntityId::generate()));
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($sis->access->actor, 'tuition.payment_plan_setting_receipt_read', new EntityId($receipt['id']))
            ->willReturnCallback(static function () use ($sis, $assignmentRef): void {
                $sis->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid payment plan proof'],
                    ['id' => $assignmentRef->value]
                );
            });
        try {
            $sis->paymentPlans($audit)->settingReceipt($assignmentRef, $schedule);
            self::fail('A damaged payment plan publication was returned.');
        } catch (CorruptHistoryException) {
            self::assertSame($receipt, $service->settingReceipt($assignmentRef, $schedule));
            self::assertNull($service->show($f['bill'])['plan']);
        }
    }

    public function testPlanQueuesRefuseChangedRoutingDuringTheRequiredAudit(): void
    {
        $f = $this->configured();
        $s = $f['s'];
        $plans = $s->paymentPlans();
        $bill = $plans->show($f['bill'], 'owner');
        $operation = new EntityId($bill['request_operation_id']);
        $plans->submitRequest($f['bill'], $operation, $bill['version'], 2, '2026-08-31', 'Fictional pending request.');
        $requests = $plans->requests();
        $id = $requests['items'][0]['account_id'];
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($s->access->actor, 'tuition.payment_plan_requests_read', $s->access->actor)
            ->willReturnCallback(static function () use ($s, $id): void {
                $s->sql->update('sis_payment_plan_requests', ['status' => 'declined'], ['id' => $id]);
            });
        try {
            $s->paymentPlans($audit)->requests();
            self::fail('Returned a pending request after its status changed during audit.');
        } catch (ConcurrentModificationException) {
            self::assertSame($requests, $plans->requests());
        }
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($s->access->actor, 'tuition.payment_plan_templates_read', $s->access->actor)
            ->willReturnCallback(static function () use ($s, $f): void {
                $s->sql->update(
                    'sis_payment_plan_templates',
                    ['name' => 'Fictional changed routing'],
                    ['id' => $f['template']->value]
                );
            });
        $first = $plans->templates();
        try {
            $s->paymentPlans($audit)->templates();
            self::fail('Returned a template page after its evidence changed during audit.');
        } catch (ConcurrentModificationException) {
            self::assertSame($first, $plans->templates());
        }
    }

    public function testDefaultActivationRetainsInvoicesAndCreatesNoMoneyAndHasOwnerView(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $before = $s->sql->rows("sis_account_entries");
        $invoice = $s->tuition()->bill($f["bill"])["invoices"];
        $this->activate($f);
        $r = $s->paymentPlans()->show($f["bill"]);
        self::assertSame("active", $r["plan"]["status"]);
        self::assertCount(2, $r["plan"]["installments"]);
        self::assertSame($before, $s->sql->rows("sis_account_entries"));
        self::assertSame($invoice, $s->tuition()->bill($f["bill"])["invoices"]);
        $owner = $s->paymentPlans()->show($f["bill"], "owner");
        $bill = $s->tuition()->bill($f['bill']);
        foreach (['student_id', 'term_id'] as $key) {
            self::assertSame($bill[$key], $r[$key]);
            self::assertArrayNotHasKey($key, $owner);
        }
        self::assertArrayNotHasKey("account_id", $owner);
        self::assertArrayNotHasKey("source_id", $owner["plan"]["sources"][0]);
    }
    public function testPaymentsCoverOtherChargesFirstAndThenEarliestInstallmentWithoutChangingSchedule(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $this->activate($f);
        $initial = $s->paymentPlans()->show($f["bill"]);
        $account = $s->accounts->get(new AccountId($initial["account_id"]));
        $operation = EntityId::generate();
        $account->post(
            $operation,
            EntryType::Payment,
            new Money(11000, "USD"),
            $s->access->actor,
        );
        $s->transactions->run(
            fn() => $s->accounts->save(
                $account,
                $s
                    ->financialCommands()
                    ->context(
                        $s->access->actor,
                        $operation,
                        "Fictional payment.",
                    ),
            ),
        );
        $now = $s->paymentPlans()->show($f["bill"]);
        self::assertSame($initial["version"], $now["version"]);
        self::assertSame(
            10000,
            $now["plan"]["installments"][0]["covered_minor"],
        );
        self::assertSame(
            $initial["plan"]["scheduled_minor"] - 10000,
            $now["plan"]["current_minor"],
        );
    }
    public function testChangedAccountRejectsReviewAndOriginalAcceptedRetrySurvivesExpiryAndCancellation(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $service = $s->paymentPlans();
        $q = $service->quote($f["bill"], "default", null);
        $pending = $service->reviewPlan(
            $f["bill"],
            0,
            "default",
            null,
            $q["definition"]["installments"],
            "Fictional stale arrangement.",
        );
        $current = $service->show($f["bill"]);
        $account = $s->accounts->get(new AccountId($current["account_id"]));
        $op = EntityId::generate();
        $account->post(
            $op,
            EntryType::Payment,
            new Money(1, "USD"),
            $s->access->actor,
        );
        $s->transactions->run(
            fn() => $s->accounts->save(
                $account,
                $s
                    ->financialCommands()
                    ->context(
                        $s->access->actor,
                        $op,
                        "Fictional later payment.",
                    ),
            ),
        );
        try {
            $service->confirm($pending["review_token"]);
            self::fail("Stale plan was accepted.");
        } catch (ConcurrentModificationException) {
        }
        $accepted = $this->activate($f);
        $plan = $service->show($f["bill"]);
        $cancel = $service->reviewCancel(
            $f["bill"],
            $plan["version"],
            "Fictional cancellation.",
        );
        $service->confirm($cancel["review_token"]);
        $operation = new EntityId($accepted['operation_id']);
        $original = $service->receipt($f['bill'], $operation, 'staff');
        self::assertSame('active', $original['action']);
        self::assertSame($accepted['definition']['remaining_minor'], $original['scheduled_minor']);
        self::assertNull($service->receipt($f['bill'], $operation, 'owner'));
        $cancelled = $service->receipt($f['bill'], new EntityId($cancel['operation_id']), 'staff');
        self::assertSame('cancelled', $cancelled['action']);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->with(
            $s->access->actor,
            'tuition.payment_plan_receipt_read',
            $f['bill'],
        )->willReturnCallback(static function () use ($s, $operation): void {
            $s->sql->update(
                'sis_history_operations',
                ['sealed_receipt' => 'fictional invalid payment plan receipt'],
                ['id' => $operation->value],
            );
        });
        try {
            $s->paymentPlans($audit)->receipt($f['bill'], $operation, 'staff');
            self::fail('Lookup returned the plan after its protected evidence changed.');
        } catch (CorruptHistoryException) {
            self::assertSame($original, $service->receipt($f['bill'], $operation, 'staff'));
        }
        $s->clock->time = $s->clock->now()->modify("+2 days");
        self::assertSame(
            "plans",
            $service->confirm($accepted["review_token"])["kind"],
        );
        self::assertSame(
            "cancelled",
            $service->show($f["bill"])["plan"]["status"],
        );
    }
    private function request(array $f): EntityId
    {
        $service = $f["s"]->paymentPlans();
        $r = $service->show($f["bill"], "owner");
        $operation = new EntityId($r["request_operation_id"]);
        $service->submitRequest(
            $f["bill"],
            $operation,
            $r["request"]["version"] ?? 0,
            3,
            "2026-08-31",
            "Fictional request.\nThree installments preferred.",
        );
        return $operation;
    }
    public function testConfirmedResultReadReturnsTheConfirmationAndRecordsNothing(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $service = $s->paymentPlans();
        $q = $service->quote($f["bill"], "default", null);
        $r = $service->reviewPlan(
            $f["bill"],
            $q["version"],
            "default",
            null,
            $q["definition"]["installments"],
            "Fictional reviewed arrangement.",
        );
        try {
            $service->confirmed($r["review_token"]);
            self::fail("An unconfirmed review has no result.");
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertTrue(true);
        }
        $result = $service->confirm($r["review_token"]);
        $tables = ["sis_history_events", "sis_history_operations", "sis_audit", "sis_account_payment_plans"];
        $before = array_map(static fn(string $t): array => $s->sql->rows($t), $tables);
        self::assertSame($result, $service->confirmed($r["review_token"]));
        self::assertSame($before, array_map(static fn(string $t): array => $s->sql->rows($t), $tables));
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $service->confirmed($r["review_token"]);
    }

    public function testOwnerRequestDoesNotActivateAndStaffAcceptanceCommitsBothDecisions(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $service = $s->paymentPlans();
        $request = $this->request($f);
        $pending = $service->show($f["bill"], "owner");
        self::assertNull($pending["plan"]);
        self::assertSame("pending", $pending["request"]["status"]);
        $queue = $service->requests();
        self::assertCount(1, $queue["items"]);
        self::assertNull($queue["after"]);
        self::assertSame($request->value, $queue["items"][0]["request_id"]);
        self::assertSame($service->show($f["bill"])["account_id"], $queue["items"][0]["account_id"]);
        self::assertFalse($pending["can_request"]);
        $q = $service->quote($f["bill"], "default", null);
        $r = $service->reviewPlan(
            $f["bill"],
            0,
            "default",
            null,
            $q["definition"]["installments"],
            "Fictional acceptance after review.",
            $request,
        );
        $service->confirm($r["review_token"]);
        $current = $service->show($f["bill"], "owner");
        self::assertSame("accepted", $current["request"]["status"]);
        self::assertSame("active", $current["plan"]["status"]);
        self::assertCount(0, $service->requests()["items"]);
        self::assertSame("", $current["request"]["decision_note"]);
        $service->submitRequest(
            $f["bill"],
            $request,
            0,
            3,
            "2026-08-31",
            "Fictional request.\nThree installments preferred.",
        );
        self::assertSame(
            "accepted",
            $service->show($f["bill"], "owner")["request"]["status"],
        );
    }
    public function testDeclineIsReasonedAndCanBeFollowedByNewRequestWithoutOverwritingOriginalRetry(): void
    {
        $f = $this->configured();
        $service = $f["s"]->paymentPlans();
        $request = $this->request($f);
        $r = $service->reviewDecline(
            $f["bill"],
            $request,
            1,
            "Fictional explanation shared with the student.",
        );
        $service->confirm($r["review_token"]);
        $owner = $service->show($f["bill"], "owner");
        self::assertSame("declined", $owner["request"]["status"]);
        self::assertNull($owner["plan"]);
        self::assertSame(
            "Fictional explanation shared with the student.",
            $owner["request"]["decision_note"],
        );
        $this->request($f);
        $original = $service->receipt($f['bill'], $request, 'owner');
        self::assertSame('submitted', $original['action']);
        self::assertSame($request->value, $original['request_id']);
        self::assertArrayNotHasKey('note', $original);
        self::assertArrayNotHasKey('student_id', $original);
        self::assertNull($service->receipt($f['bill'], $request, 'staff'));
        $operation = new EntityId($r['operation_id']);
        self::assertNull($service->receipt($f['bill'], $operation, 'owner'));
        $decline = $service->receipt($f['bill'], $operation, 'staff');
        self::assertSame('declined', $decline['action']);
        self::assertSame($request->value, $decline['request_id']);
        self::assertArrayNotHasKey('decision_note', $decline);
        $f["s"]->clock->time = $f["s"]->clock->now()->modify("+2 days");
        $service->confirm($r["review_token"]);
        self::assertSame(
            "pending",
            $service->show($f["bill"], "owner")["request"]["status"],
        );
    }
    public function testApprovalAuditFailureRetainsPendingRequestAndCreatesNoPlan(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $service = $s->paymentPlans();
        $request = $this->request($f);
        $q = $service->quote($f["bill"], "default", null);
        $r = $service->reviewPlan(
            $f["bill"],
            0,
            "default",
            null,
            $q["definition"]["installments"],
            "Fictional atomic acceptance.",
            $request,
        );
        $tables = [
            "sis_history_events",
            "sis_history_streams",
            "sis_account_payment_plans",
            "sis_payment_plan_requests",
            "sis_account_entries",
            "sis_journals",
        ];
        $before = array_map($s->sql->rows(...), $tables);
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit
            ->method("record")
            ->willThrowException(
                new \RuntimeException("Fictional required audit failure."),
            );
        try {
            $s->paymentPlans($audit)->confirm($r["review_token"]);
            self::fail("Audit must be atomic.");
        } catch (\RuntimeException $e) {
            self::assertSame(
                "Fictional required audit failure.",
                $e->getMessage(),
            );
        }
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
        $service->confirm($r["review_token"]);
        self::assertSame(
            "accepted",
            $service->show($f["bill"])["request"]["status"],
        );
    }
    public function testTemplateChangesDoNotRepriceRetainedPlansAndRecalculationKeepsOriginalEvents(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $service = $s->paymentPlans();
        $this->activate($f);
        $original = $service->show($f["bill"]);
        $d = $f["definition"];
        $d["name"] = "Fictional revised three installments";
        $d["periods"] = [
            ["due_day" => 30, "basis_points" => 3333],
            ["due_day" => 60, "basis_points" => 3333],
            ["due_day" => 90, "basis_points" => 3334],
        ];
        $r = $service->reviewTemplate(
            $f["template"],
            1,
            $d,
            "Fictional prospective change.",
        );
        $service->confirm($r["review_token"]);
        self::assertSame($original["plan"], $service->show($f["bill"])["plan"]);
        $retained = $service->quote($f["bill"], "retained", null);
        self::assertCount(2, $retained["definition"]["installments"]);
        $latest = $service->quote($f["bill"], "default", null);
        self::assertCount(3, $latest["definition"]["installments"]);
        $rows = $latest["definition"]["installments"];
        $rows[0]["minor"] -= 1;
        $rows[2]["minor"] += 1;
        $r = $service->reviewPlan(
            $f["bill"],
            1,
            "default",
            null,
            $rows,
            "Fictional adjusted recalculation.",
        );
        $count = count($s->sql->rows("sis_history_events"));
        $service->confirm($r["review_token"]);
        self::assertSame(
            $count + 1,
            count($s->sql->rows("sis_history_events")),
        );
        self::assertCount(
            3,
            $service->show($f["bill"])["plan"]["installments"],
        );
        self::assertSame(2, $service->show($f["bill"])["version"]);
    }
    public function testOwnerBoundaryAndPostingDutiesCannotBeBypassedByStaffRoleOrRequest(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $service = $s->paymentPlans();
        $owner = $s->access->actor;
        $other = $s->user();
        $s->access->actor = $other;
        try {
            $service->show($f["bill"], "owner");
            self::fail("Staff bypassed ownership.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        $s->access->actor = $owner;
        $this->request($f);
        $s->access->staff = false;
        $s->access->grants = [];
        self::assertSame(
            "pending",
            $service->show($f["bill"], "owner")["request"]["status"],
        );
        try {
            $service->quote($f["bill"], "default", null);
            self::fail("Owner activated a plan.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
    }
    public function testIndependentReviewsCannotApproveOrDeclineSamePendingRequest(): void
    {
        $f = $this->configured();
        $service = $f["s"]->paymentPlans();
        $id = $this->request($f);
        $q = $service->quote($f["bill"], "default", null);
        $approve = $service->reviewPlan(
            $f["bill"],
            0,
            "default",
            null,
            $q["definition"]["installments"],
            "Fictional concurrent approval.",
            $id,
        );
        $decline = $service->reviewDecline(
            $f["bill"],
            $id,
            1,
            "Fictional concurrent decline.",
        );
        $service->confirm($decline["review_token"]);
        try {
            $service->confirm($approve["review_token"]);
            self::fail("Resolved request accepted again.");
        } catch (ConcurrentModificationException) {
            self::assertTrue(true);
        }
        self::assertNull($service->show($f["bill"])["plan"]);
    }

    public function testNewInvoicesRequireRecalculationAndEarlierScheduledSourcesRemainOriginal(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $this->activate($f);
        $service = $s->paymentPlans();
        $before = $service->show($f["bill"]);
        $section = $s->section(fee: 1000);
        $s->service->register($f["student"]->id, $section->id, true);
        $bill = $s->tuition()->bill($f["bill"]);
        $r = $s
            ->tuition()
            ->reviewInvoice(
                $f["bill"],
                $bill["version"],
                array_map(
                    static fn(array $l): array => [
                        "key" => $l["key"],
                        "minor" => $l["minor"],
                    ],
                    $bill["lines"],
                ),
                "2026-08-31",
                "Fictional incremental invoice.",
            );
        $s->tuition()->confirm($r["review_token"]);
        $current = $service->show($f["bill"]);
        self::assertSame(
            $before["plan"]["scheduled_minor"],
            $current["plan"]["scheduled_minor"],
        );
        self::assertSame(30000, $current["plan"]["outside_plan_minor"]);
        $q = $service->quote($f["bill"], "retained", null);
        self::assertSame(60000, $q["definition"]["remaining_minor"]);
        $r = $service->reviewPlan(
            $f["bill"],
            1,
            "retained",
            null,
            $q["definition"]["installments"],
            "Fictional new-invoice recalculation.",
        );
        $service->confirm($r["review_token"]);
        self::assertSame(
            60000,
            $service->show($f["bill"])["plan"]["scheduled_minor"],
        );
    }
    public function testChargeCreditsReduceCoverageAndTheirReversalReopensTheOriginalSchedule(): void
    {
        $f = $this->configured();
        $s = $f["s"];
        $this->activate($f);
        $service = $s->paymentPlans();
        $view = $service->show($f["bill"]);
        $account = $s->accounts->get(new AccountId($view["account_id"]));
        $charge = array_values(
            array_filter(
                $account->entries(),
                static fn(array $e): bool => ($e["charge_source"] ?? null) ===
                    "term_tuition",
            ),
        )[0];
        $op = EntityId::generate();
        $account->creditCharge(
            new EntityId($charge["operation_id"]),
            $op,
            new Money(5000, "USD"),
            $s->access->actor,
            str_repeat("a", 64),
        );
        $s->transactions->run(
            fn() => $s->accounts->save(
                $account,
                $s
                    ->financialCommands()
                    ->context(
                        $s->access->actor,
                        $op,
                        "Fictional source credit.",
                    ),
            ),
        );
        self::assertSame(
            25000,
            $service->show($f["bill"])["plan"]["current_minor"],
        );
        $account = $s->accounts->get(new AccountId($view["account_id"]));
        $account->reverse($op, $s->access->actor);
        $s->transactions->run(
            fn() => $s->accounts->save(
                $account,
                $s
                    ->financialCommands()
                    ->context(
                        $s->access->actor,
                        EntityId::generate(),
                        "Fictional reversed source credit.",
                    ),
            ),
        );
        self::assertSame(
            30000,
            $service->show($f["bill"])["plan"]["current_minor"],
        );
        self::assertSame(1, $service->show($f["bill"])["version"]);
    }
}
