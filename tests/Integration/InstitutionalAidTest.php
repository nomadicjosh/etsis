<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\AidReceipt;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\RecordNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\Support\AidFixture;

final class InstitutionalAidTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/AidFixture.php";
    }

    public function testSelectedFundReadPreservesHistoryAndEarlierOffersAndRequiresCurrentDuties(): void
    {
        $f = new AidFixture();
        $offer = $f->offer();
        $input = $f->fundInput;
        $input["name"] = "Fictional revised grant";
        $review = $f->service->reviewFund($f->fund, 1, $input, "  Fictional revised publication.  ");
        self::assertSame("Fictional revised publication.", $review["reason"]);
        $f->service->confirm($review["review_token"]);
        $digest = \EventStoreFixture::historyDigest($f->g->sis->sql);
        $record = $f->service->fund($f->fund);
        self::assertSame($f->fund->value, $record["id"]);
        self::assertSame(2, $record["version"]);
        self::assertSame($input["name"], $record["definition"]["name"]);
        self::assertSame(
            "Fictional institutional grant",
            $f->service->show(new EntityId($offer["id"]))["definition"]["lines"][0]["fund"]["name"],
        );
        self::assertSame($digest, \EventStoreFixture::historyDigest($f->g->sis->sql));
        $permission = $f->g->sis->sql->one("sis_access_permissions", ["name" => "sis:aid:read"]);
        $f->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $f->staff,
            new EntityId($permission["id"]),
            false,
        );
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->service->fund($f->fund);
    }

    public function testPackagePageRefusesAnUnverifiedContinuation(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $s = $workflow->sis;
            $f = new AidFixture($s);
            $ids = [];
            for ($number = 1; $number <= 21; $number++) {
                $ids[] = $f->offer($number)['id'];
            }
            sort($ids);
            $f->asOwner();
            $first = $f->service->packages($f->account, 'owner');
            self::assertSame(array_slice($ids, 0, 20), array_column($first['items'], 'id'));
            self::assertSame($ids[19], $first['next_after']);
            $after = new EntityId($ids[19]);
            $next = $f->service->packages($f->account, 'owner', $after);
            self::assertSame([$ids[20]], array_column($next['items'], 'id'));
            self::assertSame($after->value, $next['after']);
            $stream = $s->sql->one('sis_history_streams', ['aggregate_id' => $ids[20]]);
            $event = $s->sql->rows('sis_history_events', ['stream_id' => $stream['id']], 1)[0];
            $s->sql->update('sis_history_events', ['sealed_event' => 'damaged fictional package'], [
                'id' => $event['id'],
            ]);
            $this->expectException(CorruptHistoryException::class);
            $f->service->packages($f->account, 'owner');
        } finally {
            $workflow->close();
        }
    }

    public function testPublicationReceiptRetainsAnEarlierLiabilityAndRequiresCurrentManagementAuthority(): void
    {
        $f = new AidFixture();
        $input = $f->fundInput;
        $input['name'] = 'Fictional annual grant';
        $review = $f->service->reviewFund($f->fund, 1, $input, 'Private review reason.');
        $operation = new EntityId($review['operation_id']);
        self::assertNull($f->service->publicationReceipt($operation));
        $f->service->confirm($review['review_token']);
        $input['active'] = false;
        $later = $f->service->reviewFund($f->fund, 2, $input, 'Fictional retirement.');
        $f->service->confirm($later['review_token']);
        $digest = \EventStoreFixture::historyDigest($f->g->sis->sql);
        $receipt = $f->service->publicationReceipt($operation);
        self::assertSame(2, $receipt['version']);
        self::assertSame(
            \Domain\Finance\ValueObject\LedgerSchema::hash($review['definition']),
            \Domain\Finance\ValueObject\LedgerSchema::hash($receipt['definition'])
        );
        self::assertArrayNotHasKey('actor_id', $receipt);
        self::assertArrayNotHasKey('reason', $receipt);
        self::assertFalse($f->service->fund($f->fund)['definition']['active']);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->with($f->staff, 'aid.publication_receipt_read', $f->fund)
            ->willReturnCallback(static function () use ($f, $operation): void {
                $f->g->sis->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid grant fund receipt'],
                    ['id' => $operation->value],
                );
            });
        try {
            $f->make($audit)->publicationReceipt($operation);
            self::fail('Lookup returned the grant fund after its protected publication evidence changed.');
        } catch (CorruptHistoryException) {
            self::assertSame($receipt, $f->service->publicationReceipt($operation));
        }
        self::assertSame($digest, \EventStoreFixture::historyDigest($f->g->sis->sql));
        $permission = $f->g->sis->sql->one('sis_access_permissions', ['name' => 'sis:aid:manage']);
        $f->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $f->staff,
            new EntityId($permission['id']),
            false
        );
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->service->publicationReceipt($operation);
    }

    public function testStudentAcceptancePrecedesAtomicDisbursementAndSourceLinkedReturn(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $offer = $f->offer();
        $id = new EntityId($offer["id"]);
        self::assertSame(
            12345,
            $s->accounts->get(new AccountId($f->account->value))->balance()
                ->minor,
        );
        $f->accept($id);
        $r = $f->disbursement($id);
        $operationId = new EntityId($r['operation_id']);
        self::assertNull($f->service->packageReceipt($f->account, $operationId, 'staff'));
        $paid = $f->service->confirm($r["review_token"]);
        self::assertSame(3, $paid["version"]);
        $account = $s->accounts->get(new AccountId($f->account->value));
        self::assertSame(9345, $account->balance()->minor);
        $verifier = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
        self::assertSame('verified', $verifier->verify($account->aggregateId())->status);
        $operation = AidReceipt::forFund($id, $f->fund);
        self::assertSame(
            $id->value,
            $account->entry($operation)["aid_package_id"],
        );
        self::assertSame(
            0,
            $account->paymentRefundSummary($operation)[
                "remaining_refundable_minor"
            ],
        );
        $journal = $s
            ->ledgerControl()
            ->records->sourceJournal($f->account->value, $operation->value);
        self::assertNotNull($journal);
        $review = $f->service->reviewAction(
            $id,
            3,
            "return",
            "Return the fictional grant to its source.",
        );
        $returned = $f->service->confirm($review["review_token"]);
        self::assertSame(4, $returned["version"]);
        self::assertSame('verified', $verifier->verify($account->aggregateId())->status);
        self::assertSame(
            12345,
            $s->accounts->get(new AccountId($f->account->value))->balance()
                ->minor,
        );
        $line = $r['definition']['lines'][0];
        $source = new AidReceipt([
            'package_id' => $id->value,
            'event_id' => $paid['event_id'],
            'fund_id' => $line['fund_id'],
            'minor' => $line['minor'],
            'currency' => 'USD',
            'liability' => $line['fund']['liability'],
        ]);
        $returnId = new EntityId($returned['event_id']);
        self::assertTrue($account->matchesSource($source->operation(), $source->accountSource(), null));
        self::assertFalse($account->matchesSource($source->operation(), $source->accountSource(), $returnId));
        $after = $s->accounts->get(new AccountId($f->account->value));
        self::assertTrue($after->matchesSource($source->operation(), $source->accountSource(), $returnId));
        self::assertFalse($after->matchesSource($source->operation(), $source->accountSource(), new EntityId($paid['event_id'])));
        $wrong = new AidReceipt(['event_id' => $returned['event_id']] + $source->facts);
        self::assertFalse($after->matchesSource($wrong->operation(), $wrong->accountSource(), $returnId));
        $original = $f->service->packageReceipt($f->account, $operationId, 'staff', compare: true);
        self::assertSame('disbursed', $original['status']);
        self::assertSame($paid['version'], $original['version']);
        self::assertSame(3000, $original['total_minor']);
        self::assertArrayNotHasKey('reason', $original);
        $returnReceipt = $f->service->packageReceipt($f->account, new EntityId($review['operation_id']), 'staff');
        self::assertSame('returned', $returnReceipt['status']);
        self::assertSame([
            'id' => $id->value, 'account_id' => $f->account->value, 'status' => 'returned',
            'version' => $returned['version'], 'recorded_on' => $returnReceipt['recorded_on'],
        ], $original['current']);
        $beforeLookup = \EventStoreFixture::historyDigest($s->sql);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function () use ($s, $operationId): void {
                $s->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid receipt'],
                    ['id' => $operationId->value],
                );
            }
        );
        try {
            $f->make($audit)->packageReceipt($f->account, $operationId, 'staff', compare: true);
            self::fail('A changed operation receipt could still be used to verify aid.');
        } catch (CorruptHistoryException) {
            self::assertSame($beforeLookup, \EventStoreFixture::historyDigest($s->sql));
        }
        $f->asOwner();
        self::assertNull($f->service->packageReceipt($f->account, $operationId, 'owner'));
        $f->asStaff();
        self::assertSame($paid, $f->service->confirm($r["review_token"]));
        self::assertSame(
            "returned",
            $f->service->show($id)["definition"]["status"],
        );
    }

    public function testStaffCannotAcceptForAStudentAndOwnerResponsesWithholdPrivateAccounting(): void
    {
        $f = new AidFixture();
        $offer = $f->offer();
        $id = new EntityId($offer["id"]);
        $packages = $f->service->packages($f->account);
        self::assertSame($f->student->value, $packages["student_id"]);
        self::assertSame($packages["student_id"], $packages["items"][0]["definition"]["student_id"]);
        try {
            $f->service->reviewAction($id, 1, "accept", "Staff proxy attempt.");
            self::fail("Staff accepted for the owner.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        $f->asOwner();
        $owner = $f->service->show($id, "owner");
        self::assertArrayNotHasKey("student_id", $f->service->packages($f->account, "owner"));
        self::assertArrayNotHasKey("student_id", $owner["definition"]);
        $json = json_encode($owner, JSON_THROW_ON_ERROR);
        foreach (
            ["liability", "fund_event_id", "assessed institutional", "actor_id"] as $private
        ) {
            self::assertStringNotContainsString($private, $json);
        }
        self::assertSame("offered", $owner["definition"]["status"]);
        self::assertCount(
            1,
            $f->service->packages($f->account, "owner")["items"],
        );
    }

    public function testAnOfferedOrDeclinedPackageCannotBeDisbursed(): void
    {
        $f = new AidFixture();
        $id = new EntityId($f->offer()["id"]);
        $this->expectException(
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
        $f->service->reviewAction(
            $id,
            1,
            "disburse",
            "Fictional premature posting.",
            reference: "FUND.001",
            eligible: true,
        );
    }

    public function testMultipleAwardsRetainTheirLiabilitiesAfterNewFundPublicationsAndReconcileWithThePeriod(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $other = $f->g->ledger->addAccount(
            "AID.2",
            "Fictional other grant liability",
            "USD",
            "liability",
        );
        $r = $f->service->reviewFund(
            null,
            0,
            array_replace($f->fundInput, [
                "name" => "Fictional second grant",
                "liability_id" => $other->value,
            ]),
            "Approve another fictional grant.",
        );
        $second = new EntityId($f->service->confirm($r["review_token"])["id"]);
        $input = $f->input();
        $input["lines"][] = ["fund_id" => $second->value, "minor" => 2000];
        $r = $f->service->reviewOffer(
            $f->account,
            $input,
            "Fictional combined package.",
        );
        $id = new EntityId($f->service->confirm($r["review_token"])["id"]);
        $f->accept($id);
        $f->asStaff();
        $revision = $f->service->reviewFund(
            $f->fund,
            1,
            array_replace($f->fundInput, ["liability_id" => $other->value]),
            "Change future award mapping only.",
        );
        $f->service->confirm($revision["review_token"]);
        $paid = $f->service->confirm($f->disbursement($id)["review_token"]);
        self::assertSame(
            7345,
            $s->accounts->get(new AccountId($f->account->value))->balance()
                ->minor,
        );
        $basis = $s
            ->ledgerControl()
            ->sourceBasis(
                $f->account->value,
                AidReceipt::forFund($id, $f->fund)->value,
                "USD",
            );
        self::assertSame($f->liability->value, $basis["counterpart_id"]);
        $returned = $f->service->reviewAction(
            $id,
            $paid["version"],
            "return",
            "Return both fictional grants.",
        );
        $f->service->confirm($returned["review_token"]);
        self::assertSame(
            12345,
            $s->accounts->get(new AccountId($f->account->value))->balance()
                ->minor,
        );
        $period = new EntityId(
            $s->studentLedger()->overview("USD")["periods"][0]["id"],
        );
        self::assertTrue($s->studentLedger()->reconcile($period)["done"]);
    }

    public function testAChangedAccountRejectsTheWholePendingDisbursement(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $id = new EntityId($f->offer()["id"]);
        $f->accept($id);
        $r = $f->disbursement($id);
        $a = $s->accounts->get(new AccountId($f->account->value));
        $s->finance()->post(
            new AccountId($f->account->value),
            EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Charge,
            new \Domain\Finance\ValueObject\Money(10, "USD"),
            $a->playhead(),
            "Fictional intervening charge.",
        );
        $before = $s->sql->rows("sis_history_events");
        try {
            $f->service->confirm($r["review_token"]);
            self::fail("Stale account was disbursed.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $s->sql->rows("sis_history_events"));
            self::assertSame(
                "accepted",
                $f->service->show($id)["definition"]["status"],
            );
        }
    }

    public function testExpiredUnacceptedReviewCannotPostButAnAcceptedReceiptSurvivesExpiryAndClosure(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $id = new EntityId($f->offer()["id"]);
        $f->accept($id);
        $r = $f->disbursement($id);
        $s->clock->time = $s->clock->time->modify("+21 minutes");
        try {
            $f->service->confirm($r["review_token"]);
            self::fail("Expired review posted.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        $fresh = $f->disbursement($id);
        $paid = $f->service->confirm($fresh["review_token"]);
        $service = $s->studentLedger();
        $period = new EntityId($service->overview("USD")["periods"][0]["id"]);
        $scan = $service->reconcile($period);
        $close = $service->reviewClosing(
            $period,
            false,
            $scan["continuation"],
            "Fictional aid period close.",
        );
        $service->confirm($close["review_token"]);
        $s->clock->time = $s->clock->time->modify("+21 minutes");
        self::assertSame($paid, $f->service->confirm($fresh["review_token"]));
    }

    public function testRequiredAuditFailureRollsBackAidAccountJournalsAndPeriodCheckpointsTogether(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $id = new EntityId($f->offer()["id"]);
        $f->accept($id);
        $r = $f->disbursement($id);
        $audit = new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                throw new \RuntimeException(
                    "Fictional required audit failure.",
                );
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $s->sql->rows("sis_history_events");
        try {
            $f->make($audit)->confirm($r["review_token"]);
            self::fail("Missing audit committed.");
        } catch (\RuntimeException $e) {
            self::assertSame(
                "Fictional required audit failure.",
                $e->getMessage(),
            );
        }
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        self::assertSame(
            12345,
            $s->accounts->get(new AccountId($f->account->value))->balance()
                ->minor,
        );
        self::assertSame(
            "accepted",
            $f->service->show($id)["definition"]["status"],
        );
    }

    public function testCurrentDutyRevocationBlocksAnOriginalAcceptedRetry(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $id = new EntityId($f->offer()["id"]);
        $f->accept($id);
        $r = $f->disbursement($id);
        $f->service->confirm($r["review_token"]);
        $p = $s->sql->one("sis_access_permissions", [
            "name" => "sis:aid:disburse",
        ]);
        $f->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $f->staff,
            new EntityId($p["id"]),
            false,
        );
        $this->expectException(
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $f->service->confirm($r["review_token"]);
    }

    public function testAidCreditsCannotUseOrdinaryPaymentReversalOrCashRefundAllocation(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $id = new EntityId($f->offer()["id"]);
        $f->accept($id);
        $f->service->confirm($f->disbursement($id)["review_token"]);
        $a = $s->accounts->get(new AccountId($f->account->value));
        $op = AidReceipt::forFund($id, $f->fund);
        try {
            $a->reverse($op, $f->staff);
            self::fail("Generic reversal accepted aid.");
        } catch (\DomainException) {
            self::assertFalse($a->entry($op)["reversed"]);
        }
        self::assertFalse($a->canCorrectAmount($op));
        self::assertFalse($a->canCorrectPaymentDetails($op));
        $a->post(
            EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Payment,
            new \Domain\Finance\ValueObject\Money(10000, "USD"),
            $f->staff,
            true,
        );
        $this->expectException(\DomainException::class);
        $a->postingBalance(
            \Domain\Finance\Enum\EntryType::Refund,
            new \Domain\Finance\ValueObject\Money(100, "USD"),
            \Domain\Finance\ValueObject\RefundAllocation::forPayment($op, 100),
        );
    }

    public function testOwnerDeclineIsFinalAndOtherOwnersCannotReadOrAcceptTheOffer(): void
    {
        $f = new AidFixture();
        $id = new EntityId($f->offer()["id"]);
        $f->g->sis->access->actor = $f->g->sis->user();
        try {
            $f->service->show($id, "owner");
            self::fail("Foreign owner read the offer.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        $f->asOwner();
        $r = $f->service->reviewAction($id, 1, "decline", "", "owner");
        $f->service->confirm($r["review_token"], "owner");
        self::assertSame(
            "declined",
            $f->service->show($id, "owner")["definition"]["status"],
        );
    }

    public function testFinalAwardPublicationChangeRollsBackTheWholeDisbursement(): void
    {
        $f = new AidFixture();
        $s = $f->g->sis;
        $id = new EntityId($f->offer()["id"]);
        $f->accept($id);
        $review = $f->disbursement($id);
        $audit = new class ($f) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private AidFixture $f)
            {
            }
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                $r = $this->f->service->reviewFund(
                    $this->f->fund,
                    1,
                    array_replace($this->f->fundInput, ["active" => false]),
                    "Fictional final source change.",
                );
                $this->f->service->confirm($r["review_token"]);
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $s->sql->rows("sis_history_events");
        try {
            $f->make($audit)->confirm($review["review_token"]);
            self::fail("Changed fund was accepted.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        self::assertSame(
            "accepted",
            $f->service->show($id)["definition"]["status"],
        );
        self::assertSame(
            12345,
            $s->accounts->get(new AccountId($f->account->value))->balance()
                ->minor,
        );
    }

    public function testTheUtcDeadlineCannotBeExtendedByTheLocalClockDate(): void
    {
        $f = new AidFixture();
        $input = $f->input();
        $input["deadline"] = "2026-08-10";
        $r = $f->service->reviewOffer(
            $f->account,
            $input,
            "Fictional same-day offer.",
        );
        $id = new EntityId($f->service->confirm($r["review_token"])["id"]);
        $f->g->sis->clock->time = new \DateTimeImmutable(
            "2026-08-10T18:00:00-07:00",
        );
        $f->asOwner();
        try {
            $f->service->reviewAction($id, 1, 'accept', '', 'owner');
            self::fail('UTC-expired acceptance was allowed.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        $decline = $f->service->reviewAction($id, 1, 'decline', '', 'owner');
        $f->service->confirm($decline['review_token'], 'owner');
        self::assertSame('declined', $f->service->show($id, 'owner')['definition']['status']);
    }

    public function testReservedOnlineMoneyCannotBeConsumedByAnAidDisbursement(): void
    {
        $f = new AidFixture();
        $id = new EntityId($f->offer()["id"]);
        $f->accept($id);
        $f->asStaff();
        $f->checkout->checkout(EntityId::generate(), $f->account);
        $f->g->client->onPerform = static function (): never {
            throw new \DomainException("Fictional pending provider response.");
        };
        self::assertSame(
            1,
            $f->g->campus->worker($f->g->gateway)->run()["waiting"],
        );
        $this->expectException(
            \Domain\Payments\Exception\CapturePendingException::class,
        );
        $f->disbursement($id);
    }

    public function testConfirmedReviewReadsBackWithoutRecording(): void
    {
        $f = new AidFixture();
        $sql = $f->g->sis->sql;
        $input = $f->fundInput;
        $input["name"] = "Fictional read-back grant";
        $review = $f->service->reviewFund($f->fund, 1, $input, "Fictional read-back publication.");
        $before = [$sql->rows("sis_audit"), $sql->rows("sis_history_events")];
        try {
            $f->service->confirmed($review["review_token"]);
            self::fail("An unconfirmed aid review read back.");
        } catch (RecordNotFoundException) {
        }
        self::assertSame($before, [$sql->rows("sis_audit"), $sql->rows("sis_history_events")]);
        $saved = $f->service->confirm($review["review_token"]);
        $after = [$sql->rows("sis_audit"), $sql->rows("sis_history_events")];
        self::assertSame($saved, $f->service->confirmed($review["review_token"]));
        self::assertSame($after, [$sql->rows("sis_audit"), $sql->rows("sis_history_events")]);
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->service->confirmed($review["review_token"], "owner");
    }
}
