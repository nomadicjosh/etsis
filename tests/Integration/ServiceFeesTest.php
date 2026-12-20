<?php

declare(strict_types=1);

namespace Tests\ServiceFees;

use Domain\Admissions\Service\ApplicationFormService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Portal\Service\HostedCheckout;
use Domain\ServiceFee\Service\ServiceFeeCheckout;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlApplicationFormRepository;
use Infrastructure\Persistence\Repository\SqlServiceFeeRepository;
use PHPUnit\Framework\TestCase;

final class ServiceFeesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/CampusFixture.php";
    }
    private function fixture(bool $waivers = true, ?\SisFixture $sis = null): array
    {
        $c = new \CampusFixture($sis);
        $f = $c->sis;
        $student = $f->student();
        $fees = $f->fees();
        $fees->savePolicy("transcript", 0, 2500, "USD", $waivers);
        $fee = $fees->prepare(
            $student->personId,
            "transcript",
            ["student_id" => $student->id->value],
            "staff",
        );
        return [$c, $student, new EntityId($fee["fee_id"])];
    }
    private function confirm(\SisFixture $f, array $r): array
    {
        return $f
            ->fees()
            ->confirm(
                new EntityId($r["fee_id"]),
                new EntityId($r["operation_id"]),
                $r["action"],
                $r["details"],
                $r["reason"],
                $r["revision"],
                $r["review_token"],
            );
    }
    private function pay(
        \SisFixture $f,
        EntityId $fee,
        int $amount = 2500,
    ): array {
        $r = $f->fees()->review(
            $fee,
            "payment",
            [
                "minor" => $amount,
                "method" => "cash",
                "reference" => "Fictional receipt",
            ],
            "Fictional cash received.",
        );
        $this->confirm($f, $r);
        return $r;
    }
    private function checkout(\CampusFixture $c): ServiceFeeCheckout
    {
        $f = $c->sis;
        return new ServiceFeeCheckout(
            $f->fees(),
            new SqlServiceFeeRepository($f->sql, $f->financeRecoveryCopies()),
            $c->payments,
            $c->gateway,
            new HostedCheckout(
                $c->payments,
                $c->gateway,
                $c->cipher,
                $f->transactions,
                $f->clock,
                $c->captureLedger(),
            ),
            $f->admissions,
            $f->access,
            $f->transactions,
            $f->audit,
            $f->clock,
            $f->feeLedger(),
        );
    }
    public function testDefaultRequiresNoFeeAndChangesDoNotBackfillHistoricalRequests(): void
    {
        $c = new \CampusFixture();
        $f = $c->sis;
        $s = $f->student();
        $id = EntityId::generate();
        $c->service->requestTranscript($id, $s->id, "pickup", "");
        self::assertSame([], $f->sql->rows("sis_service_fees"));
        $f->fees()->savePolicy("transcript", 0, 2500, "USD", true);
        $c->service->requestTranscript($id, $s->id, "pickup", "");
        self::assertCount(1, $f->sql->rows("sis_transcript_requests"));
        self::assertSame([], $f->sql->rows("sis_service_fees"));
        $this->expectException(ValidationException::class);
        $c->service->requestTranscript(
            EntityId::generate(),
            $s->id,
            "pickup",
            "",
        );
    }
    public function testPartialPaymentCannotClearAndReceiptWaiverAndRequestAreAtomicHistoricalFacts(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $this->pay($f, $fee, 1000);
        try {
            $c->service->requestTranscript($fee, $s->id, "pickup", "");
            self::fail("Unpaid fee bypassed.");
        } catch (ValidationException) {
            self::assertSame([], $f->sql->rows("sis_transcript_requests"));
        }
        $r = $f
            ->fees()
            ->review($fee, "waive", [], "Fictional approved hardship waiver.");
        $this->confirm($f, $r);
        $this->confirm($f, $r);
        $c->service->requestTranscript($fee, $s->id, "pickup", "");
        $show = $f->fees()->show($fee, "staff");
        self::assertTrue($show["waived"]);
        self::assertSame(1000, $show["net_minor"]);
        self::assertSame($fee->value, $show["applied_to"]);
        self::assertCount(4, $f->sql->rows("sis_history_events"));
        self::assertStringContainsString(
            "hardship",
            json_encode($f->fees()->timeline($fee, "staff")),
        );
        self::assertStringNotContainsString(
            "hardship",
            json_encode($f->fees()->timeline($fee, "owner")),
        );
        self::assertSame(
            $fee->value,
            $f->sql->one("sis_transcript_requests", ["id" => $fee->value])[
                "fee_id"
            ],
        );
        $this->expectException(ValidationException::class);
        $c->service->requestTranscript(
            EntityId::generate(),
            $s->id,
            "pickup",
            "",
        );
    }
    public function testOriginalQuotesSurvivePolicyChangesAndWaiverCanBeDisabled(): void
    {
        [$c, $s, $fee] = $this->fixture(false);
        $f = $c->sis;
        self::assertFalse($f->fees()->show($fee, 'owner')['policy_changed']);
        $f->fees()->savePolicy("transcript", 1, 0, "EUR", true);
        self::assertTrue($f->fees()->show($fee, 'owner')['policy_changed']);
        self::assertTrue($f->fees()->show($fee, 'staff')['policy_changed']);
        self::assertSame(
            $fee->value,
            $f
                ->fees()
                ->prepare(
                    $s->personId,
                    "transcript",
                    ["student_id" => $s->id->value],
                    "owner",
                )["fee_id"],
        );
        self::assertSame(
            "USD",
            $f->fees()->show($fee, "owner")["policy"]["currency"],
        );
        $this->expectException(ValidationException::class);
        $f->fees()->review($fee, "waive", [], "Waiver forbidden by the quote.");
    }
    public function testReassessmentAfterCorrectionPreservesWaiverCurrencyAndChecksForAnotherWaiver(): void
    {
        [$campus, , $fee] = $this->fixture();
        $f = $campus->sis;
        $fees = $f->fees();
        $waiver = $fees->review($fee, 'waive', [], 'Fictional original waiver.');
        $this->confirm($f, $waiver);
        $fees->savePolicy('transcript', 1, 1200, 'EUR', true);
        self::assertSame('waiver', $fees->show($fee, 'staff')['reassessment_block']);
        $this->confirm($f, $fees->review($fee, 'void_waiver', [
            'waiver_id' => $waiver['operation_id'], 'minor' => 2500,
        ], 'Fictional verified correction.'));
        self::assertSame('waiver_currency', $fees->show($fee, 'staff')['reassessment_block']);
        try {
            $fees->review($fee, 'reassess', [], 'Different currency.');
            self::fail('The original waiver currency must be preserved.');
        } catch (ValidationException) {
            self::assertSame('USD', $fees->findReceipt($fee, new EntityId($waiver['operation_id']))['currency']);
        }
        $fees->savePolicy('transcript', 2, 1200, 'USD', true);
        $review = $fees->review($fee, 'reassess', [], 'Fictional updated quote.');
        $this->confirm($f, $fees->review($fee, 'waive', [], 'Fictional new waiver.'));
        try {
            $this->confirm($f, $review);
            self::fail('A new waiver must invalidate a pending reassessment.');
        } catch (ConcurrentModificationException) {
            self::assertSame('waiver', $fees->show($fee, 'staff')['reassessment_block']);
            self::assertSame(2500, $fees->show($fee, 'owner')['policy']['minor']);
        }
    }

    public function testRefundBalancesRetainTheQuoteInForceBeforeAndAfterReassessment(): void
    {
        [$campus, , $fee] = $this->fixture();
        $sis = $campus->sis;
        $fees = $sis->fees();
        $payment = $this->pay($sis, $fee, 2500);
        $refund = function (int $amount) use ($sis, $fees, $fee, $payment): EntityId {
            $review = $fees->review($fee, 'refund', [
                'payment_id' => $payment['operation_id'],
                'minor' => $amount,
                'reference' => 'Fictional completed refund ' . $amount,
            ], 'Fictional confirmed refund.');
            $this->confirm($sis, $review);
            return new EntityId($review['operation_id']);
        };
        $first = $refund(500);
        $fees->savePolicy('transcript', 1, 1000, 'USD', true);
        $this->confirm($sis, $fees->review($fee, 'reassess', [], 'Fictional revised fee.'));
        $second = $refund(300);
        $refund(700);
        $items = $fees->timeline($fee, 'owner')['items'];
        $earlier = ['quote_minor' => 2500, 'basis' => 'quote', 'due_minor' => 500, 'excess_minor' => 0];
        $later = ['quote_minor' => 1000, 'basis' => 'quote', 'due_minor' => 0, 'excess_minor' => 700];
        $paid = ['quote_minor' => 2500, 'basis' => 'quote', 'due_minor' => 0, 'excess_minor' => 0];
        self::assertSame($paid, $items[4]['balance_after']);
        self::assertSame($paid, $fees->findReceipt($fee, new EntityId($payment['operation_id']))['balance_after']);
        self::assertSame($earlier, $items[3]['balance_after']);
        self::assertSame($later, $items[1]['balance_after']);
        self::assertSame(0, $items[0]['balance_after']['excess_minor']);
        self::assertSame($earlier, $fees->findReceipt($fee, $first)['balance_after']);
        self::assertSame($later, $fees->findReceipt($fee, $second)['balance_after']);
        self::assertSame([], $sis->sql->rows('sis_transcript_requests'));
    }

    public function testRefundDuringAWaiverChangesOnlyTheAmountReopenedByALaterCorrection(): void
    {
        [$campus, , $fee] = $this->fixture();
        $f = $campus->sis;
        $fees = $f->fees();
        $payment = $this->pay($f, $fee, 500);
        $waiver = $fees->review($fee, 'waive', [], 'Fictional waiver.');
        $this->confirm($f, $waiver);
        $details = ['waiver_id' => $waiver['operation_id'], 'minor' => 2000];
        $stale = $fees->review($fee, 'void_waiver', $details, 'Fictional waiver correction.');
        $refund = $fees->review($fee, 'refund', [
            'payment_id' => $payment['operation_id'],
            'minor' => 200,
            'reference' => 'Fictional refund receipt',
        ], 'Fictional completed refund.');
        $this->confirm($f, $refund);
        try {
            $this->confirm($f, $stale);
            self::fail('The correction ignored an intervening refund.');
        } catch (ConcurrentModificationException) {
            self::assertTrue($fees->show($fee, 'owner')['waived']);
        }
        $details['minor'] = 2200;
        $correction = $fees->review($fee, 'void_waiver', $details, 'Updated waiver correction.');
        $this->confirm($f, $correction);
        $items = $fees->timeline($fee, 'owner')['items'];
        self::assertSame([2200, 200, 2000, 500, null], array_column($items, 'minor'));
        $balance = ['quote_minor' => 2500, 'basis' => 'waived', 'due_minor' => 0, 'excess_minor' => 0];
        $reopened = ['quote_minor' => 2500, 'basis' => 'quote', 'due_minor' => 2200, 'excess_minor' => 0];
        self::assertSame(2000, $items[3]['balance_after']['due_minor']);
        self::assertSame($reopened, $items[0]['balance_after']);
        self::assertSame($reopened, $fees->findReceipt($fee, new EntityId($correction['operation_id']))['balance_after']);
        self::assertSame($balance, $items[2]['balance_after']);
        self::assertSame($balance, $fees->findReceipt($fee, new EntityId($waiver['operation_id']))['balance_after']);
        self::assertSame($balance, $items[1]['balance_after']);
        self::assertSame($balance, $fees->findReceipt($fee, new EntityId($refund['operation_id']))['balance_after']);
        self::assertSame($items[2]['version'], $items[0]['waiver_version']);
        self::assertSame($items[3]['version'], $items[1]['payment_version']);
        self::assertSame(300, $fees->show($fee, 'owner')['net_minor']);
    }

    public function testWaiverCorrectionKeepsTheReceiptAndCannotFollowAnotherWaiverOrAnAcceptedRequest(): void
    {
        [$c, $student, $fee] = $this->fixture();
        $f = $c->sis;
        $fees = $f->fees();
        $this->pay($f, $fee, 500);
        $first = $fees->review($fee, 'waive', [], 'Fictional waiver later found in error.');
        $this->confirm($f, $first);
        $details = ['waiver_id' => $first['operation_id'], 'minor' => 2000];
        self::assertSame($first['operation_id'], $fees->show($fee, 'staff')['correctable_waiver_id']);
        self::assertArrayNotHasKey('correctable_waiver_id', $fees->show($fee, 'owner'));
        foreach ([['minor' => 2500] + $details, ['waiver_id' => EntityId::generate()->value] + $details] as $bad) {
            try {
                $fees->review($fee, 'void_waiver', $bad, 'Invalid correction.');
                self::fail('A different waiver or amount was accepted.');
            } catch (ValidationException) {
                self::assertTrue($fees->show($fee, 'staff')['waived']);
            }
        }
        $review = $fees->review($fee, 'void_waiver', $details, 'Fictional documented correction.');
        $competing = $fees->review($fee, 'void_waiver', $details, 'Competing correction.');
        $saved = $this->confirm($f, $review);
        $owner = $fees->show($fee, 'owner');
        self::assertFalse($owner['waived']);
        self::assertFalse($owner['cleared']);
        self::assertSame(500, $owner['net_minor']);
        self::assertCount(1, $owner['payments']);
        self::assertSame([], $owner['refunds']);
        $proof = $fees->findReceipt($fee, new EntityId($review['operation_id']));
        self::assertSame($first['operation_id'], $proof['waiver_id']);
        self::assertSame(2000, $proof['minor']);
        $history = $fees->timeline($fee, 'owner');
        self::assertSame('void_waiver', $history['items'][0]['action']);
        self::assertSame(3, $history['items'][0]['waiver_version']);
        self::assertSame('waive', $fees->timeline($fee, 'owner', 4)['items'][0]['action']);
        self::assertStringNotContainsString($first['operation_id'], json_encode($history, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('documented correction', json_encode($history, JSON_THROW_ON_ERROR));
        try {
            $c->service->requestTranscript($fee, $student->id, 'pickup', '');
            self::fail('The corrected waiver still cleared the request.');
        } catch (ValidationException) {
            self::assertSame([], $f->sql->rows('sis_transcript_requests'));
        }
        $next = $fees->review($fee, 'waive', [], 'Independent waiver approval.');
        $this->confirm($f, $next);
        try {
            $this->confirm($f, $competing);
            self::fail('An older review removed the new waiver.');
        } catch (ConcurrentModificationException) {
            self::assertSame($next['operation_id'], $fees->show($fee, 'staff')['correctable_waiver_id']);
        }
        $details['waiver_id'] = $next['operation_id'];
        $race = $fees->review($fee, 'void_waiver', $details, 'Review before submission.');
        $c->service->requestTranscript($fee, $student->id, 'pickup', '');
        self::assertSame($saved, $this->confirm($f, $review));
        self::assertArrayNotHasKey('correctable_waiver_id', $fees->show($fee, 'staff'));
        try {
            $this->confirm($f, $race);
            self::fail('A waiver was removed after submission.');
        } catch (ConcurrentModificationException) {
            self::assertTrue($fees->show($fee, 'owner')['waived']);
        }
        $this->expectException(ValidationException::class);
        $fees->review($fee, 'void_waiver', $details, 'Ineligible after submission.');
    }

    public function testStaleReviewAndChangedReasonAreRejectedButOriginalAcceptedRetrySurvivesExpiry(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $r = $f->fees()->review($fee, "waive", [], "Fictional waiver.");
        $this->pay($f, $fee, 1000);
        try {
            $this->confirm($f, $r);
            self::fail("Stale fee review confirmed.");
        } catch (ConcurrentModificationException) {
            self::assertFalse($f->fees()->show($fee, "staff")["waived"]);
        }
        $r = $f->fees()->review($fee, "waive", [], "Fictional waiver.");
        $this->confirm($f, $r);
        $f->clock->time = $f->clock->time->modify("+1 day");
        $this->confirm($f, $r);
        $r["reason"] = "Changed reason";
        $this->expectException(ValidationException::class);
        $this->confirm($f, $r);
    }
    public function testReceiptChecksDoNotCommitAndRecheckCurrentAuthorityAfterAudit(): void
    {
        [$c, , $fee] = $this->fixture();
        $f = $c->sis;
        $r = $f->fees()->review($fee, 'waive', [], 'Fictional waiver.');
        $args = [$fee, new EntityId($r['operation_id']), 'waive', [], $r['reason'], $r['revision'], $r['review_token']];
        $before = $f->sql->rows('sis_history_events');
        try {
            $f->fees()->receipt(...$args);
            self::fail('An unconfirmed waiver cannot have a receipt.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $f->sql->rows('sis_history_events'));
            self::assertFalse($f->fees()->show($fee, 'staff')['waived']);
        }
        $saved = $this->confirm($f, $r);
        $events = $f->sql->rows('sis_history_events');
        $f->clock->time = $f->clock->time->modify('+1 day');
        self::assertSame($saved, $f->fees()->receipt(...$args));
        try {
            $f->fees()->receipt(...array_replace($args, [4 => 'Changed waiver.']));
            self::fail('The receipt requires the original reviewed reason.');
        } catch (ValidationException) {
            self::assertSame($events, $f->sql->rows('sis_history_events'));
        }
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($f->access->actor, 'service_fee.receipt_read', $fee)
            ->willReturnCallback(static function () use ($f): void {
                $f->access->staff = false;
                $f->access->grants = [];
            });
        $this->expectException(AccessDeniedException::class);
        $f->fees($audit)->receipt(...$args);
    }

    public function testDecisionReferenceAloneIsScopedToThePersonAndOriginalStaffMember(): void
    {
        [$campus, $student, $fee] = $this->fixture();
        $f = $campus->sis;
        $person = $student->personId;
        $other = $f->student()->personId;
        $payment = $this->pay($f, $fee, 1000);
        $operation = new EntityId($payment['operation_id']);
        $review = $f->fees()->review($fee, 'waive', [], 'Fictional remaining fee waiver.');
        $this->confirm($f, $review);
        $another = $f->user();
        $before = $f->sql->rows('sis_history_events');
        $exact = $f->fees()->findReceipt($fee, $operation);
        $expected = $exact + ['person_id' => $person->value];
        self::assertSame(
            $expected + ['linked_student_id' => $student->id->value],
            $f->fees()->findPersonReceipt($person, $operation),
        );
        $f->access->staff = false;
        $f->access->grants = ['sis:fees:manage', 'sis:person:manage'];
        self::assertSame($expected, $f->fees()->findPersonReceipt($person, $operation));
        $f->access->staff = true;
        foreach ([[$other, $operation], [$person, $fee], [$person, EntityId::generate()]] as [$target, $reference]) {
            try {
                $f->fees()->findPersonReceipt($target, $reference);
                self::fail('A different person or unknown decision exposed a payment.');
            } catch (RecordNotFoundException) {
                self::assertSame($before, $f->sql->rows('sis_history_events'));
            }
        }
        $f->access->actor = $another;
        $this->expectException(RecordNotFoundException::class);
        $f->fees()->findPersonReceipt($person, $operation);
    }

    public function testStaffCanFindOnlyTheirOwnRecordedFeeDecisionAfterTheTabCloses(): void
    {
        [$c, , $fee] = $this->fixture();
        $f = $c->sis;
        $payment = $this->pay($f, $fee, 1000);
        $review = $f->fees()->review($fee, 'waive', [], 'Fictional remaining fee waiver.');
        $operation = new EntityId($review['operation_id']);
        try {
            $f->fees()->findReceipt($fee, $operation);
            self::fail('A review is not a recorded decision.');
        } catch (RecordNotFoundException) {
            $this->confirm($f, $review);
        }
        $f->clock->time = $f->clock->time->modify('+1 day');
        $before = $f->sql->rows('sis_history_events');
        $receipt = $f->fees()->findReceipt($fee, $operation);
        self::assertSame(1500, $receipt['minor']);
        self::assertSame(1000, $receipt['net_minor']);
        self::assertSame('waive', $receipt['action']);
        $original = $f->fees()->findReceipt($fee, new EntityId($payment['operation_id']));
        self::assertSame('payment', $original['action']);
        self::assertSame(1000, $original['minor']);
        self::assertArrayNotHasKey('reason', $original);
        self::assertArrayNotHasKey('reference', $original);
        self::assertSame($before, $f->sql->rows('sis_history_events'));
        $timeline = $f->fees()->timeline($fee, 'owner')['items'];
        self::assertSame(1500, $timeline[0]['minor']);
        self::assertSame(1000, $timeline[0]['net_minor']);
        self::assertNull($timeline[0]['reason']);
        $f->access->actor = $f->user();
        $this->expectException(RecordNotFoundException::class);
        $f->fees()->findReceipt($fee, $operation);
    }

    public function testAStaffFeeDecisionRequiresItsOriginalOperationReceiptAndCurrentDuties(): void
    {
        [$c, $student, $fee] = $this->fixture();
        $f = $c->sis;
        $payment = $this->pay($f, $fee);
        $operation = new EntityId($payment['operation_id']);
        $before = $f->sql->rows('sis_audit');
        $receipt = $f->sql->one('sis_history_operations', ['id' => $operation->value]);
        $f->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation->value]);
        try {
            $f->fees()->findPersonReceipt($student->personId, $operation);
            self::fail('An unknown operation exposed an assessment.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $f->sql->rows('sis_audit'));
        }
        try {
            $f->fees()->findReceipt($fee, $operation);
            self::fail('The original operation receipt was missing.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $f->sql->rows('sis_audit'));
        } finally {
            $f->sql->insert('sis_history_operations', $receipt);
        }
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action, EntityId $subject) use ($f): void {
                $f->audit->record($actor, $action, $subject);
                $f->access->staff = false;
                $f->access->grants = [];
            }
        );
        foreach ([true, false] as $byPerson) {
            $f->access->staff = true;
            try {
                $fees = $f->fees($audit);
                if ($byPerson) {
                    $fees->findPersonReceipt($student->personId, $operation);
                } else {
                    $fees->findReceipt($fee, $operation);
                }
                self::fail('The fee decision was returned after permission loss during audit.');
            } catch (AccessDeniedException) {
                self::assertFalse($f->access->staff);
                self::assertSame($before, $f->sql->rows('sis_audit'));
            }
        }
    }

    public function testStaffHistoryPagesKeepTheSelectedFeeAndRecheckAccessAfterAudit(): void
    {
        [$c, $student, $fee] = $this->fixture();
        $f = $c->sis;
        for ($i = 0; $i < 20; ++$i) {
            $this->pay($f, $fee, 10);
        }
        $fees = $f->fees();
        $list = $fees->page($student->personId, 'staff');
        self::assertSame($student->personId->value, $list['person_id']);
        self::assertNull($list['after']);
        self::assertSame([$fee->value], array_column($list['items'], 'fee_id'));
        $first = $fees->timeline($fee, 'staff');
        self::assertSame($fee->value, $first['fee_id']);
        self::assertSame(201, $first['before']);
        self::assertSame(range(21, 2), array_column($first['items'], 'version'));
        self::assertSame(2, $first['next_before']);
        self::assertSame(200, $first['items'][0]['net_minor']);
        self::assertSame(10, $first['items'][19]['net_minor']);
        $this->pay($f, $fee, 10);
        $last = $fees->timeline($fee, 'staff', $first['next_before']);
        self::assertSame(2, $last['before']);
        self::assertSame([1], array_column($last['items'], 'version'));
        self::assertNull($last['next_before']);
        self::assertSame([null], array_unique(array_column($fees->timeline($fee, 'owner')['items'], 'reason')));
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($f->access->actor, 'service_fee.history_read', $fee)
            ->willReturnCallback(static function () use ($f): void {
                $f->access->staff = false;
                $f->access->grants = [];
            });
        $this->expectException(AccessDeniedException::class);
        $f->fees($audit)->timeline($fee, 'staff');
    }

    public function testFeeHistoryRejectsChangedEvidenceBeforeReturningAnExactRefund(): void
    {
        [$campus, , $fee] = $this->fixture();
        $f = $campus->sis;
        $payment = $this->pay($f, $fee, 1500);
        $fees = $f->fees();
        $refund = $fees->review($fee, 'refund', [
            'payment_id' => $payment['operation_id'],
            'minor' => 500,
            'reference' => 'Fictional completed partial refund',
        ], 'Fictional staff verified the partial refund.');
        $this->confirm($f, $refund);
        $saved = $fees->timeline($fee, 'staff', paymentVersion: 2, adjustmentVersion: 3);
        self::assertSame(1000, $saved['payment_net_after_minor']);
        self::assertSame(1500, $saved['adjustment']['balance_after']['due_minor']);

        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($f->access->actor, 'service_fee.history_read', $fee)
            ->willReturnCallback(static function () use ($f, $fee): void {
                $f->sql->update('sis_service_fees', ['source_hash' => str_repeat('0', 64)], ['id' => $fee->value]);
            });
        try {
            $f->fees($audit)->timeline($fee, 'staff', paymentVersion: 2, adjustmentVersion: 3);
            self::fail('A partial refund was returned from inconsistent fee history.');
        } catch (CorruptHistoryException) {
            self::assertSame($saved, $fees->timeline($fee, 'staff', paymentVersion: 2, adjustmentVersion: 3));
        }
    }

    public function testFeeLookupRejectsAReceiptChangedDuringItsAudit(): void
    {
        [$campus, $student, $fee] = $this->fixture();
        $f = $campus->sis;
        $review = $f->fees()->review($fee, 'waive', [], 'Fictional approved waiver.');
        $saved = $this->confirm($f, $review);
        $operation = new EntityId($review['operation_id']);
        $reference = $f->fees()->findPersonReceipt($student->personId, $operation);
        $before = \EventStoreFixture::historyDigest($f->sql);
        $args = [$fee, $operation, 'waive', [], $review['reason'], $review['revision'], $review['review_token']];
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::exactly(2))->method('record')->willReturnCallback(
            static function () use ($f, $operation): void {
                $f->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid fee receipt'],
                    ['id' => $operation->value],
                );
            }
        );
        foreach ([
            fn () => $f->fees($audit)->findPersonReceipt($student->personId, $operation),
            fn () => $f->fees($audit)->receipt(...$args),
        ] as $lookup) {
            try {
                $lookup();
                self::fail('A damaged fee decision was returned after the required audit.');
            } catch (CorruptHistoryException) {
                self::assertSame($before, \EventStoreFixture::historyDigest($f->sql));
            }
        }
        self::assertSame($reference, $f->fees()->findPersonReceipt($student->personId, $operation));
        self::assertSame($saved, $f->fees()->receipt(...$args));
    }

    public function testUnusedQuoteCanBeReassessedWithoutRewritingEarlierQuotesOrReceipts(): void
    {
        [$context, $student, $fee] = $this->fixture();
        $f = $context->sis;
        $fees = $f->fees();
        $first = $fees->show($fee, 'owner')['policy'];
        $fees->savePolicy('transcript', 1, 1200, 'EUR', false);
        $stale = $fees->review($fee, 'reassess', [], 'Apply updated policy to this unused transcript quote.');
        $fees->savePolicy('transcript', 2, 1500, 'EUR', true);
        try {
            $this->confirm($f, $stale);
            self::fail('The old comparison must not reassess under a superseded policy.');
        } catch (ConcurrentModificationException) {
            self::assertSame($first, $fees->show($fee, 'staff')['policy']);
        }
        $review = $fees->review($fee, 'reassess', [], 'Use the current transcript policy.');
        $receipt = $this->confirm($f, $review);
        $updated = $fees->show($fee, 'owner');
        self::assertSame(1500, $updated['policy']['minor']);
        self::assertSame('EUR', $updated['policy']['currency']);
        self::assertFalse($updated['cleared']);
        self::assertSame($fee->value, $updated['fee_id']);
        $fees->savePolicy('transcript', 3, 0, 'USD', false);
        $zero = $fees->review($fee, 'reassess', [], 'Use the policy that disables this fee.');
        $this->confirm($f, $zero);
        self::assertTrue($fees->show($fee, 'owner')['cleared']);
        $context->service->requestTranscript($fee, $student->id, 'pickup', '');
        self::assertSame($fee->value, $fees->show($fee, 'owner')['applied_to']);
        self::assertSame($receipt, $this->confirm($f, $review));
        $original = $fees->findReceipt($fee, new EntityId($review['operation_id']));
        self::assertSame($first, $original['previous_policy']);
        self::assertSame($updated['policy'], $original['policy']);
        self::assertSame('EUR', $original['currency']);
        $history = $fees->timeline($fee, 'owner');
        self::assertSame(['apply', 'reassess', 'reassess', 'assess'], array_column($history['items'], 'action'));
        self::assertSame($first, $history['items'][3]['policy']);
        self::assertSame($first, $history['items'][2]['previous_policy']);
        self::assertSame([null], array_unique(array_column($history['items'], 'reason')));
        self::assertSame([], $fees->show($fee, 'staff')['payments']);
        self::assertSame([], $fees->show($fee, 'staff')['refunds']);
    }

    public function testReassessingAnUnusedApplicationToZeroPreservesItsClearanceReference(): void
    {
        $f = new \SisFixture();
        $person = $f->legacyPerson($f->access->actor, 'Fictional', 'Applicant')->id;
        $forms = new ApplicationFormService(
            new SqlApplicationFormRepository($f->sql),
            $f->admissionsService(),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->submissionService(),
        );
        $form = $forms->save(null, $f->program, 'Fictional reassessment form', [
            ['key' => 'statement', 'label' => 'Statement', 'type' => 'textarea', 'required' => true],
        ], null);
        $forms->publish($form->id, 0);
        $f->fees()->savePolicy('application', 0, 5000, 'USD', false);
        $target = ['program_id' => $f->program->value, 'term_id' => $f->term->value];
        $original = $f->fees()->prepare($person, 'application', $target, 'staff');
        $fee = new EntityId($original['fee_id']);
        $f->fees()->savePolicy('application', 1, 0, 'USD', false);
        $review = $f->fees()->review($fee, 'reassess', [], 'Apply the current zero-fee policy.');
        $this->confirm($f, $review);
        $application = $forms->submit($fee, $form->id, $person, $f->term, [
            'statement' => 'Fictional application answer',
        ]);
        self::assertSame($application->value, $f->fees()->show($fee, 'staff')['applied_to']);
        $proof = $f->feeLedger()->load($fee)->state()['applied_reference'];
        self::assertSame($fee->value, $proof['fee_id']);
        self::assertSame(0, $proof['minor']);
        self::assertFalse($proof['waived']);
    }

    public function testReassessmentRejectsAnEarlierCheckoutAndRequiresAReviewedCurrentQuote(): void
    {
        [$context, , $fee] = $this->fixture();
        $f = $context->sis;
        $fees = $f->fees();
        $fees->savePolicy('transcript', 1, 1500, 'USD', true);
        $review = $fees->review($fee, 'reassess', [], 'Use the newer policy for the unused quote.');
        $this->confirm($f, $review);
        $checkout = $this->checkout($context);
        try {
            $checkout->checkout($fee, policyRevision: 1);
            self::fail('An older displayed quote must not start checkout.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $f->sql->rows('sis_portal_payments'));
        }
        $checkout->checkout($fee, policyRevision: 2);
        self::assertSame(1500, (int) $f->sql->rows('sis_portal_payments')[0]['amount_minor']);
        $f->clock->time = $f->clock->time->modify('+2 hours');
        $fees->savePolicy('transcript', 2, 1000, 'USD', true);
        $current = $fees->show($fee, 'staff');
        self::assertArrayNotHasKey('can_reassess', $current);
        self::assertSame('activity', $current['reassessment_block']);
        $this->expectException(ValidationException::class);
        $fees->review($fee, 'reassess', [], 'An earlier checkout still belongs to the quoted amount.');
    }

    public function testPartialPaymentAndWaiverUseTheReassessedCurrencyInTheirOriginalHistory(): void
    {
        [$context, , $fee] = $this->fixture();
        $sis = $context->sis;
        $fees = $sis->fees();
        $fees->savePolicy('transcript', 1, 1200, 'EUR', true);
        $this->confirm($sis, $fees->review($fee, 'reassess', [], 'Fictional revised quote.'));
        $payment = $this->pay($sis, $fee, 500);
        $waiver = $fees->review($fee, 'waive', [], 'Fictional waiver of the remainder.');
        $this->confirm($sis, $waiver);
        $before = $sis->sql->rows('sis_history_events');
        $items = $fees->timeline($fee, 'owner')['items'];
        self::assertSame('USD', $items[3]['policy']['currency']);
        self::assertSame('EUR', $items[2]['policy']['currency']);
        foreach ([$waiver, $payment] as $index => $review) {
            $receipt = $fees->findReceipt($fee, new EntityId($review['operation_id']));
            self::assertSame('EUR', $items[$index]['currency']);
            self::assertSame($receipt['currency'], $items[$index]['currency']);
            self::assertSame($receipt['balance_after'], $items[$index]['balance_after']);
        }
        self::assertSame(700, $items[1]['balance_after']['due_minor']);
        self::assertSame(0, $items[0]['balance_after']['due_minor']);
        self::assertSame($items[1], $fees->timeline($fee, 'owner', paymentVersion: 3)['payment']);
        self::assertSame($before, $sis->sql->rows('sis_history_events'));
    }

    public function testReassessmentRequiresFreshReviewAfterPaymentAndKeepsTheReceiptCurrency(): void
    {
        [$context, , $fee] = $this->fixture();
        $f = $context->sis;
        $fees = $f->fees();
        $fees->savePolicy('transcript', 1, 900, 'USD', true);
        $review = $fees->review($fee, 'reassess', [], 'Reassess an unused quote.');
        $this->pay($f, $fee, 100);
        try {
            $this->confirm($f, $review);
            self::fail('An intervening payment must invalidate the pending reassessment.');
        } catch (ConcurrentModificationException) {
            self::assertSame(2500, $fees->show($fee, 'staff')['policy']['minor']);
        }
        self::assertTrue($fees->show($fee, 'staff')['can_reassess']);
        $fresh = $fees->review($fee, 'reassess', [], 'Reassess after checking the recorded manual receipt.');
        $this->confirm($f, $fresh);
        self::assertSame(900, $fees->show($fee, 'staff')['policy']['minor']);
        self::assertSame(100, $fees->show($fee, 'staff')['net_minor']);
        $fees->savePolicy('transcript', 2, 900, 'EUR', true);
        self::assertArrayNotHasKey('can_reassess', $fees->show($fee, 'staff'));
        $this->expectException(ValidationException::class);
        $fees->review($fee, 'reassess', [], 'A manual receipt cannot change currency.');
    }

    public function testActualRefundIsCappedAndDoesNotUndoAcceptedRequestOrItsRetry(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $p = $this->pay($f, $fee);
        $c->service->requestTranscript($fee, $s->id, "pickup", "");
        $r = $f->fees()->review(
            $fee,
            "refund",
            [
                "payment_id" => $p["operation_id"],
                "minor" => 2500,
                "reference" => "Fictional completed refund",
            ],
            "Actual refund confirmed.",
        );
        $this->confirm($f, $r);
        $refund = $f->fees()->findReceipt($fee, new EntityId($r['operation_id']));
        self::assertSame('applied', $refund['balance_after']['basis']);
        self::assertSame(0, $refund['balance_after']['due_minor']);
        self::assertSame($p['operation_id'], $refund['payment_id']);
        self::assertSame(0, $refund['net_minor']);
        self::assertSame(2500, $f->fees()->findReceipt($fee, new EntityId($p['operation_id']))['net_minor']);
        $c->service->requestTranscript($fee, $s->id, "pickup", "");
        self::assertSame(
            "pending",
            $f->sql->one("sis_transcript_requests", ["id" => $fee->value])[
                "status"
            ],
        );
        self::assertSame(0, $f->fees()->show($fee, "staff")["net_minor"]);
        $this->expectException(ValidationException::class);
        $f->fees()->review(
            $fee,
            "refund",
            [
                "payment_id" => $p["operation_id"],
                "minor" => 1,
                "reference" => "Duplicate refund",
            ],
            "Cannot refund twice.",
        );
    }
    public function testACompletedRefundReferenceCannotBeRecordedTwiceForOnePayment(): void
    {
        [$context, , $fee] = $this->fixture();
        $f = $context->sis;
        $fees = $f->fees();
        $payment = $this->pay($f, $fee);
        $details = [
            'payment_id' => $payment['operation_id'],
            'minor' => 1000,
            'reference' => 'Fictional completed refund',
        ];
        $first = $fees->review($fee, 'refund', $details, 'Verified completed refund.');
        $competing = $fees->review($fee, 'refund', $details, 'Competing review of the same refund.');
        $receipt = $this->confirm($f, $first);
        try {
            $this->confirm($f, $competing);
            self::fail('The competing review must not record the same refund.');
        } catch (ConcurrentModificationException) {
            self::assertSame(1500, $fees->show($fee, 'staff')['net_minor']);
        }
        try {
            $fees->review($fee, 'refund', $details, 'Fresh attempt to record the same refund.');
            self::fail('The already recorded reference must not be offered for confirmation.');
        } catch (ValidationException $exception) {
            self::assertSame('reference', $exception->errors[0]['field']);
        }
        $second = $fees->review($fee, 'refund', array_replace($details, [
            'reference' => 'Fictional separate completed refund',
        ]), 'Verified a separate refund for this payment.');
        $this->confirm($f, $second);
        self::assertSame($receipt, $this->confirm($f, $first));
        self::assertSame(500, $fees->show($fee, 'staff')['net_minor']);
        self::assertCount(2, $fees->show($fee, 'staff')['refunds']);
    }

    public function testOwnerFeeReferencesStayBoundToTheOriginalServiceAcrossPages(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $this->assertOwnerFeeReferences($this->fixture(sis: $workflow->sis));
        } finally {
            $workflow->close();
        }
    }

    private function assertOwnerFeeReferences(array $fixture): void
    {
        [$campus, $student, $first] = $fixture;
        $f = $campus->sis;
        $fees = $f->fees();
        $person = $student->personId;
        $lookup = static fn(string $purpose, EntityId $fee): array =>
            $fees->page($person, 'owner', purpose: $purpose, fee: $fee);
        $current = $first;
        for ($index = 0; $index < 10; ++$index) {
            $this->pay($f, $current);
            $campus->service->requestTranscript($current, $student->id, 'pickup', '');
            $next = $fees->prepare($person, 'transcript', ['student_id' => $student->id->value], 'owner');
            $current = new EntityId($next['fee_id']);
        }
        $events = $f->sql->rows('sis_history_events');
        $recent = $fees->page($person, 'owner', purpose: 'transcript');
        self::assertCount(10, $recent['items']);
        self::assertNotContains($first->value, array_column($recent['items'], 'fee_id'));
        $after = new EntityId($recent['next_after']);
        $older = $fees->page($person, 'owner', $after, 'transcript');
        $match = $lookup('transcript', $first);
        $staff = $fees->page($person, 'staff', fee: $first);
        self::assertSame([$first->value], array_column($staff['items'], 'fee_id'));
        self::assertSame($first->value, $staff['fee_id']);
        self::assertSame([], $fees->page($person, 'staff', fee: EntityId::generate())['items']);
        try {
            $fees->page($person, 'staff', $after, fee: $first);
            self::fail('Staff combined an assessment lookup with a page boundary.');
        } catch (\InvalidArgumentException) {
            self::assertSame($events, $f->sql->rows('sis_history_events'));
        }
        self::assertSame($older['items'], $match['items']);
        self::assertSame($first->value, $match['items'][0]['fee_id']);
        self::assertSame($first->value, $match['fee_id']);
        self::assertNull($match['next_after']);
        self::assertNull($match['after']);
        self::assertSame([], $fees->page($person, 'owner', purpose: 'application')['items']);
        self::assertSame([], $lookup('application', $first)['items']);
        self::assertSame([], $lookup('transcript', EntityId::generate())['items']);
        self::assertStringNotContainsString('Fictional receipt', json_encode($match));
        try {
            $fees->page($person, 'owner', $after, 'application');
            self::fail('A transcript boundary continued an application fee page.');
        } catch (AccessDeniedException) {
            self::assertSame($events, $f->sql->rows('sis_history_events'));
        }
        foreach ([$first, $after] as $id) {
            $key = ['id' => $id->value];
            $row = $f->sql->one('sis_service_fees', $key);
            $f->sql->update('sis_service_fees', ['source_hash' => str_repeat('0', 64)], $key);
            try {
                $fees->page($person, 'owner', $id->value === $first->value ? null : $after, 'transcript');
                self::fail('A damaged assessment supplied fee-page continuation evidence.');
            } catch (CorruptHistoryException) {
                self::assertSame($events, $f->sql->rows('sis_history_events'));
            } finally {
                $f->sql->update('sis_service_fees', ['source_hash' => $row['source_hash']], $key);
            }
        }
    }

    public function testOwnerAndStaffScopesAreSeparateAndRelinkingProtectsEarlierPayer(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $f->access->staff = false;
        self::assertCount(1, $f->fees()->page($s->personId, "owner")["items"]);
        try {
            $f->fees()->review($fee, "waive", [], "Owner cannot waive.");
            self::fail("Owner waived fee.");
        } catch (AccessDeniedException) {
            self::assertFalse($f->fees()->show($fee, "owner")["waived"]);
        }
        $nextOwner = $f->user();
        $f->sql->update(
            "sis_persons",
            ["owner_user_id" => $nextOwner->value],
            ["id" => $s->personId->value],
        );
        try {
            $f->fees()->show($fee, "owner");
            self::fail("Old owner retained access.");
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $f->access->actor = $nextOwner;
        $this->expectException(AccessDeniedException::class);
        $f->fees()->show($fee, "owner");
    }
    public function testWriteReadBacksReturnTheWriteResultsAndRecordNothing(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $fees = $f->fees();
        $tables = fn(): array => [
            $f->sql->rows("sis_history_events"),
            $f->sql->rows("sis_history_operations"),
            $f->sql->rows("sis_audit"),
            $f->sql->rows("sis_service_fees"),
            $f->sql->rows("sis_service_fee_policies"),
            $f->sql->rows("sis_portal_payments"),
        ];
        $target = ["student_id" => $s->id->value];
        $prepared = $fees->prepare($s->personId, "transcript", $target, "staff");
        self::assertSame($fee->value, $prepared["fee_id"]);
        $before = $tables();
        self::assertSame($prepared, $fees->prepared($s->personId, "transcript", $target, "staff"));
        $policies = $fees->policies();
        self::assertSame(
            array_diff_key($policies["transcript"], ["purpose" => true]),
            $fees->savedPolicy("transcript", 1),
        );
        self::assertSame($before, $tables());
        try {
            $fees->savedPolicy("transcript", 2);
            self::fail("A fee policy revision that was never saved was read back.");
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $tables());
        }
        $other = $f->student();
        try {
            $fees->prepared($other->personId, "transcript", ["student_id" => $other->id->value], "staff");
            self::fail("A fee that was never prepared was read back.");
        } catch (RecordNotFoundException) {
            self::assertSame($before, $tables());
        }
        $checkout = $this->checkout($c);
        $started = $checkout->checkout($fee);
        $after = $tables();
        $calls = count($c->gateway->calls);
        self::assertSame($started, $checkout->checkoutPage($fee));
        self::assertSame($after, $tables());
        self::assertCount($calls, $c->gateway->calls);
        $original = $f->access->actor;
        $f->access->actor = $f->user();
        try {
            $checkout->checkoutPage($fee);
            self::fail("Another user read back the owner's fee checkout.");
        } catch (AccessDeniedException) {
            self::assertSame($after, $tables());
        }
        $f->access->actor = $original;
        $f->access->staff = false;
        $f->access->grants = [];
        try {
            $fees->prepared($s->personId, "transcript", $target, "staff");
            self::fail("A user without fee permission read back a prepared fee.");
        } catch (AccessDeniedException) {
            self::assertSame($after, $tables());
        }
    }
    public function testHostedConfirmationIsExactIdempotentAndCreatesNoStudentAccount(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $accounts = count($f->sql->rows("sis_student_accounts"));
        $checkout = $this->checkout($c);
        $first = $checkout->checkout($fee);
        self::assertSame($first, $checkout->checkout($fee));
        self::assertCount(1, $c->gateway->calls);
        self::assertFalse($f->fees()->show($fee, "owner")["cleared"]);
        $payment = $f->sql->rows("sis_portal_payments")[0];
        self::assertNull($payment["account_id"]);
        self::assertSame("transcript", $payment["purpose"]);
        self::assertStringNotContainsString(
            "checkout.stripe.com",
            $payment["encrypted_url"],
        );
        $c->gateway->confirmation = [
            "payment" => $payment["id"],
            "session" => $payment["session_id"],
            "minor" => 2499,
            "currency" => "USD",
        ];
        try {
            $c->confirmation->receive("{}", "fictional-valid-signature");
            $c->worker()->run();
            self::fail("Mismatched payment.");
        } catch (\DomainException) {
            self::assertFalse($f->fees()->show($fee, "owner")["cleared"]);
        }
        $c->gateway->confirmation["minor"] = 2500;
        $c->gateway->available = false;
        $c->confirmation->receive("{}", "fictional-valid-signature");
        $c->worker()->run();
        $c->confirmation->receive("{}", "fictional-valid-signature");
        $c->worker()->run();
        self::assertTrue($f->fees()->show($fee, "owner")["cleared"]);
        self::assertCount(1, $f->fees()->show($fee, "owner")["payments"]);
        self::assertSame(
            $accounts,
            count($f->sql->rows("sis_student_accounts")),
        );
        self::assertSame(
            ["url" => null, "cleared" => true],
            $checkout->checkout($fee),
        );
    }
    public function testLateAuthorizationAfterWaiverAndApplicationIsCancelledWithoutCollectingFunds(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $this->checkout($c)->checkout($fee);
        $p = $f->sql->rows("sis_portal_payments")[0];
        $this->confirm(
            $f,
            $f
                ->fees()
                ->review(
                    $fee,
                    "waive",
                    [],
                    "Fictional waiver while checkout pending.",
                ),
        );
        $c->service->requestTranscript($fee, $s->id, "pickup", "");
        $c->gateway->confirmation = [
            "payment" => $p["id"],
            "session" => $p["session_id"],
            "minor" => 2500,
            "currency" => "USD",
        ];
        $c->confirmation->receive("{}", "fictional-valid-signature");
        $c->worker()->run();
        self::assertSame(0, $f->fees()->show($fee, "staff")["net_minor"]);
        self::assertTrue($f->fees()->show($fee, "staff")["waived"]);
        self::assertSame(
            $fee->value,
            $f->fees()->show($fee, "staff")["applied_to"],
        );
    }
    public function testRequiredAuditFailureRollsBackFeeAndProofAndProjectionWrites(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $r = $f->fees()->review($fee, "waive", [], "Fictional waiver.");
        $failing = new class implements AuditTrail {
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                throw new \RuntimeException("Fictional audit failure.");
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        try {
            $f->fees($failing)->confirm(
                $fee,
                new EntityId($r["operation_id"]),
                $r["action"],
                $r["details"],
                $r["reason"],
                $r["revision"],
                $r["review_token"],
            );
            self::fail("Audit failed open.");
        } catch (\RuntimeException) {
            self::assertSame(1, $f->fees()->show($fee, "staff")["version"]);
        }
        $this->confirm($f, $r);
        self::assertTrue($f->fees()->show($fee, "staff")["waived"]);
    }
    public function testApplicationFeeGuardsStaffWritesAndPreservesOriginalOwnerSubmissionRetry(): void
    {
        $f = new \SisFixture();
        $person = $f->legacyPerson($f->access->actor, "Fictional", "Prospect")
            ->id;
        $forms = new ApplicationFormService(
            new SqlApplicationFormRepository($f->sql),
            $f->admissionsService(),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->submissionService(),
        );
        $form = $forms->save(
            null,
            $f->program,
            "Fictional fee form",
            [
                [
                    "key" => "statement",
                    "label" => "Statement",
                    "type" => "textarea",
                    "required" => true,
                ],
            ],
            null,
        );
        $forms->publish($form->id, 0);
        $f->fees()->savePolicy("application", 0, 5000, "USD", true);
        try {
            $f->submissionService()->apply(
                EntityId::generate(),
                $person,
                $f->program,
                $f->term,
            );
            self::fail("Staff bypassed required fee.");
        } catch (ValidationException) {
            self::assertSame([], $f->sql->rows("sis_applications"));
        }
        $a = $f->fees()->prepare(
            $person,
            "application",
            [
                "program_id" => $f->program->value,
                "term_id" => $f->term->value,
            ],
            "owner",
        );
        $fee = new EntityId($a["fee_id"]);
        $read = static fn(): array => $f->fees()->applicationClearance($person, $fee, $f->program, $f->term);
        self::assertSame([
            'person_id' => $person->value,
            'fee_id' => $fee->value,
            'target' => ['program_id' => $f->program->value, 'term_id' => $f->term->value],
            'cleared' => false,
        ], $read());
        try {
            $f->fees()->applicationClearance($person, $fee, $f->program, EntityId::generate());
            self::fail('Fee clearance followed a different intake.');
        } catch (AccessDeniedException) {
            self::assertFalse($read()['cleared']);
        }
        $this->pay($f, $fee, 5000);
        self::assertTrue($read()['cleared']);
        $f->access->staff = false;
        $duties = ['sis:admissions:manage', 'sis:person:manage', 'sis:fees:manage'];
        foreach ($duties as $missing) {
            $f->access->grants = array_diff($duties, [$missing]);
            try {
                $read();
                self::fail('Intake clearance was released without the full set of duties.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $f->access->grants = [];
        $app = $forms->submit($fee, $form->id, $person, $f->term, [
            "statement" => "Private answer",
        ]);
        self::assertSame(
            $app->value,
            $f->fees()->show($fee, "owner")["applied_to"],
        );
        $f->access->staff = true;
        try {
            $read();
            self::fail('Applied fee was returned as an active intake clearance.');
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $f->fees()->savePolicy("application", 1, 9000, "EUR", false);
        $f->access->staff = false;
        self::assertSame(
            $app->value,
            $forms->submit($fee, $form->id, $person, $f->term, [
                "statement" => "Private answer",
            ])->value,
        );
        $events = iterator_to_array(
            \EventStoreFixture::framework(
                $f->connection->queryBuilder(),
            )->getAggregateHistoryFor(
                new \Domain\Admissions\ValueObject\AdmissionDecisionId(
                    $app->value,
                ),
            ),
        );
        self::assertSame(
            $fee->value,
            $events[0]->metadata()["service_fee"]["fee_id"],
        );
        $f->access->staff = true;
        $f->fees()->savePolicy("application", 2, 5000, "USD", true);
        $quote = $f->fees()->prepare(
            $person,
            "application",
            [
                "program_id" => $f->program->value,
                "term_id" => $f->term->value,
            ],
            "staff",
        );
        $secondFee = new EntityId($quote["fee_id"]);
        $this->confirm(
            $f,
            $f
                ->fees()
                ->review(
                    $secondFee,
                    "waive",
                    [],
                    "Fictional direct intake waiver.",
                ),
        );
        $secondApp = EntityId::generate();
        $f->submissionService()->apply(
            $secondApp,
            $person,
            $f->program,
            $f->term,
        );
        $f->submissionService()->apply(
            $secondApp,
            $person,
            $f->program,
            $f->term,
        );
        self::assertSame(
            $secondApp->value,
            $f->fees()->show($secondFee, "staff")["applied_to"],
        );
        self::assertCount(2, $f->sql->rows("sis_applications"));
        self::assertSame([], $f->sql->rows("sis_student_accounts"));

        $staff = $f->fees()->show($fee, 'staff');
        self::assertSame($person->value, $staff['person_id']);
        self::assertArrayNotHasKey('linked_student_id', $staff);
        $admitted = $f->legacyApplication($person, $f->program, $f->term);
        $f->legacyAdmissionDecision($admitted->id, true);
        $student = $f->legacyStudent($admitted->id);
        $staff = $f->fees()->show($fee, 'staff');
        self::assertSame($student->id->value, $staff['linked_student_id']);
        self::assertSame($a['target'], $staff['target']);
        self::assertArrayNotHasKey('linked_student_id', $f->fees()->show($fee, 'owner'));
        $f->access->staff = false;
        $f->access->grants = $duties;
        self::assertArrayNotHasKey('linked_student_id', $f->fees()->show($fee, 'staff'));
        self::assertCount(3, $f->sql->rows('sis_applications'));
    }
    public function testChangedBalanceAndMultipleAuthorizationsCannotExceedTheFeeBalance(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $checkout = $this->checkout($c);
        $checkout->checkout($fee);
        $this->pay($f, $fee, 1000);
        $checkout->checkout($fee);
        self::assertSame([2500, 1500], array_column($c->gateway->calls, 1));
        foreach ($f->sql->rows("sis_portal_payments") as $payment) {
            $c->gateway->confirmation = [
                "payment" => $payment["id"],
                "session" => $payment["session_id"],
                "minor" => (int) $payment["amount_minor"],
                "currency" => "USD",
            ];
            $c->confirmation->receive("{}", "fictional-valid-signature");
            $c->worker()->run();
        }
        self::assertSame(2500, $f->fees()->show($fee, "staff")["net_minor"]);
        self::assertCount(2, $f->fees()->show($fee, "staff")["payments"]);
    }
    public function testAuthenticatedConfirmationCanArriveBeforeUrlAttachment(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $payment = EntityId::generate();
        $c->payments->add($payment, [
            "account_id" => null,
            "fee_id" => $fee->value,
            "purpose" => "transcript",
            "owner_user_id" => $f->access->actor->value,
            "amount_minor" => 2500,
            "currency" => "USD",
            "session_id" => "pending:" . $payment->value,
            "status" => "pending",
            "expires_at" => $f->clock->now()->getTimestamp() + 3600,
        ]);
        $c->gateway->confirmation = [
            "payment" => $payment->value,
            "session" => "cs_test_" . $payment->value,
            "minor" => 2500,
            "currency" => "USD",
        ];
        $c->confirmation->receive("{}", "fictional-valid-signature");
        $c->worker()->run();
        self::assertSame("paid", $c->payments->find($payment)["status"]);
        self::assertSame(2500, $f->fees()->show($fee, "staff")["net_minor"]);
        $f->sql->update(
            "sis_service_fees",
            ["source_hash" => str_repeat("f", 64)],
            ["id" => $fee->value],
        );
        $this->expectException(
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
        $f->fees()->show($fee, "staff");
    }
    public function testSubmissionAuditFailureRollsBackTheAcceptedFeeAndRequestTogether(): void
    {
        [$c, $s, $fee] = $this->fixture();
        $f = $c->sis;
        $this->pay($f, $fee);
        $f->connection->pdo->exec(
            "CREATE TRIGGER fee_test_audit BEFORE INSERT ON sis_audit " .
                "WHEN NEW.action='transcript.requested' BEGIN SELECT RAISE(ABORT,'Fictional audit failure'); END",
        );
        $failed = false;
        try {
            $c->service->requestTranscript($fee, $s->id, "pickup", "");
        } catch (\Throwable) {
            $failed = true;
        }
        self::assertTrue($failed);
        self::assertSame([], $f->sql->rows("sis_transcript_requests"));
        self::assertNull($f->fees()->show($fee, "staff")["applied_to"]);
        self::assertSame(2, $f->fees()->show($fee, "staff")["version"]);
        $f->connection->pdo->exec("DROP TRIGGER fee_test_audit");
        $f->connection->pdo->exec(
            "CREATE TRIGGER fee_test_detached AFTER INSERT ON sis_audit "
                . "WHEN NEW.action='transcript.requested' BEGIN "
                . "UPDATE sis_transcript_requests SET fee_id=NULL; END"
        );
        try {
            $c->service->requestTranscript($fee, $s->id, "pickup", "");
            self::fail('Submission succeeded with a changed fee reference.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame([], $f->sql->rows("sis_transcript_requests"));
            self::assertNull($f->fees()->show($fee, "staff")["applied_to"]);
            self::assertSame(2, $f->fees()->show($fee, "staff")["version"]);
        }
        $f->connection->pdo->exec("DROP TRIGGER fee_test_detached");
        $c->service->requestTranscript($fee, $s->id, "pickup", "");
        self::assertSame(
            $fee->value,
            $f->fees()->show($fee, "staff")["applied_to"],
        );
    }
    public function testTwoInitialPolicySavesCannotReplaceTheFirstAcceptedPolicy(): void
    {
        $f = new \SisFixture();
        $repo = new SqlServiceFeeRepository($f->sql, $f->financeRecoveryCopies());
        $repo->savePolicy(
            "application",
            new \Domain\ServiceFee\ValueObject\FeePolicy(1, 2500, "USD", false),
            0,
        );
        try {
            $repo->savePolicy(
                "application",
                new \Domain\ServiceFee\ValueObject\FeePolicy(
                    1,
                    5000,
                    "EUR",
                    true,
                ),
                0,
            );
            self::fail(
                "A competing initial policy replaced the accepted policy.",
            );
        } catch (ConcurrentModificationException) {
            self::assertSame(2500, $repo->policy("application")->minor);
            self::assertFalse($repo->policy("application")->waivers);
        }
    }
}
