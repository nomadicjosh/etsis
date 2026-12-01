<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellOverpaymentFixture;

final class PellOverpaymentTest extends TestCase
{
    private function fixture(array $amounts = [3000], int $returned = 0): PellOverpaymentFixture
    {
        require_once dirname(__DIR__) . "/Support/PellOverpaymentFixture.php";
        return new PellOverpaymentFixture($amounts, $returned);
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail("Unsupported overpayment assessment succeeded.");
    }

    public function testWholeYearAssessmentCombinesPeriodsWithoutChangingOriginalFactsOrMoney(): void
    {
        $f = $this->fixture([2000, 1000]);
        $s = $f->g->f->sap->sap->aid->g->sis;
        $student = $f->g->f->sap->sap->aid->student;
        $events = $s->sql->rows("sis_history_events");
        $money = [$s->sql->rows("sis_student_accounts"), $s->sql->rows("sis_journals")];
        $saved = $f->save();
        $view = $f->service->show($student, 2026);
        self::assertSame(1, $saved["version"]);
        self::assertSame("repayment_review", $view["summary"]["status"]);
        self::assertSame(3000, $view["definition"]["result"]["review_minor"]);
        self::assertCount(2, $view["definition"]["sources"]["members"]);
        self::assertTrue($view["sources_current"]);
        self::assertSame($events, array_slice($s->sql->rows("sis_history_events"), 0, count($events)));
        self::assertSame($money, [$s->sql->rows("sis_student_accounts"), $s->sql->rows("sis_journals")]);
        self::assertCount(1, $s->sql->rows("sis_pell_overpayments"));
    }

    public function testSmallOriginalExceptionNeverWaivesASmallRemainingBalanceOfALargerOverpayment(): void
    {
        foreach (
            [
                [2499, 0, "small_original", 0],
                [2500, 0, "repayment_review", 2500],
                [3000, 2999, "repayment_review", 1],
                [3000, 3000, "no_balance", 0],
            ] as [$gross, $returned, $status, $review]
        ) {
            $f = $this->fixture([$gross], $returned);
            $f->save();
            $view = $f->service->show($f->g->f->sap->sap->aid->student, 2026);
            self::assertSame($status, $view["summary"]["status"]);
            self::assertSame($review, $view["definition"]["result"]["review_minor"]);
        }
    }

    public function testEveryQualificationIsRequiredAndCrossPeriodExternalDuplicatesAreRejected(): void
    {
        $f = $this->fixture([2000, 1000]);
        foreach (
            ["complete_qualified", "initial_qualified", "responsibility_qualified", "qualified"] as $flag
        ) {
            $this->reject(fn() => $f->save(input: array_replace($f->input(), [$flag => false])));
        }
        $first = $f->g->f->ledger->load($f->cases[0]);
        $second = $f->g->f->ledger->load($f->cases[1]);
        $entries = $second["definition"]["pell_review"]["payment_reconciliation"]["entries"];
        unset($entries[0]["voided_on"]);
        $replacement = array_replace($entries[0], [
            "id" => EntityId::generate()->value,
            "replaces_id" => $entries[0]["id"],
            "source_reference" =>
                $first["definition"]["pell_review"]["payment_reconciliation"]["entries"][0][
                    "source_reference"
                ],
        ]);
        $entries[0]["voided"] = true;
        $entries[0]["void_reason"] = "Fictional corrected external identity.";
        $entries[] = $replacement;
        $f->g->f->save($f->cases[1], 3, [
            "kind" => "reconcile_pell",
            "entries" => $entries,
            "pending" => false,
            "pending_reference" => null,
            "reference" => "FICTIONAL.PRIVATE.DUPLICATE",
            "qualified" => true,
        ]);
        $this->reject(fn() => $f->save());
    }

    public function testLaterSourceChangesMakeTheCurrentAssessmentStaleAndWithdrawalPreservesTheOriginal(): void
    {
        $f = $this->fixture();
        $f->save();
        $student = $f->g->f->sap->sap->aid->student;
        $f->update(3);
        self::assertFalse($f->service->show($student, 2026)["sources_current"]);
        $f->save(1, ["kind" => "withdraw", "qualified" => true]);
        self::assertTrue($f->service->show($student, 2026)["summary"]["withdrawn"]);
        self::assertFalse($f->service->show($student, 2026, version: 1)["summary"]["withdrawn"]);
        $this->reject(fn() => $f->save(2), ConcurrentModificationException::class);
    }

    public function testPrivateOwnerViewsAndCurrentFinancialAuthorityProtectReadsWritesAndRetries(): void
    {
        $f = $this->fixture();
        $f->save();
        $student = $f->g->f->sap->sap->aid->student;
        $s = $f->g->f->sap->sap->aid->g->sis;
        $f->g->f->sap->sap->aid->asOwner();
        $view = $f->service->show($student, 2026, "owner");
        self::assertSame("repayment_review", $view["summary"]["status"]);
        foreach (
            [
                "PRIVATE",
                "source_hash",
                "original_minor",
                "reference",
                "definition",
                "responsibility_qualified",
            ] as $key
        ) {
            self::assertStringNotContainsString($key, json_encode($view, JSON_THROW_ON_ERROR));
        }
        self::assertArrayNotHasKey("sources", $view);
        $s->access->actor = EntityId::generate();
        $this->reject(fn() => $f->service->show($student, 2026, "owner"), AccessDeniedException::class);
        $this->reject(fn() => $f->save(1), AccessDeniedException::class);
        $f->g->f->sap->sap->aid->asStaff();
        $p = new EntityId($s->sql->one("sis_access_permissions", ["name" => "sis:finance:post"])["id"]);
        $f->g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $p, false);
        $this->reject(
            fn() => $f->save(1, ["kind" => "withdraw", "qualified" => true]),
            AccessDeniedException::class,
        );
    }

    public function testFinalSourceAuthorityAndAuditFailuresRollBackTheNewStreamAndRoutingHeader(): void
    {
        foreach (["source", "authority", "audit"] as $failure) {
            $f = $this->fixture();
            $s = $f->g->f->sap->sap->aid->g->sis;
            $f->service = $f->make(
                new class ($f, $failure) implements AuditTrail {
                    public function __construct(private PellOverpaymentFixture $f, private string $failure)
                    {
                    }
                    public function forSubject(EntityId $subject): array
                    {
                        return [];
                    }
                    public function record(EntityId $actor, string $action, EntityId $subject): void
                    {
                        if ($action === "pell_overpayment.recorded") {
                            if ($this->failure === "source") {
                                $this->f->update(3);
                            } elseif ($this->failure === "authority") {
                                $s = $this->f->g->f->sap->sap->aid->g->sis;
                                $p = new EntityId(
                                    $s->sql->one("sis_access_permissions", ["name" => "sis:finance:post"])[
                                        "id"
                                    ],
                                );
                                $this->f->g->f->sap->sap->aid->g->roles->assign(
                                    GrantKind::UserPermission,
                                    $actor,
                                    $p,
                                    false,
                                );
                            } else {
                                throw new \RuntimeException("Fictional unavailable audit.");
                            }
                        }
                    }
                },
            );
            $before = $s->sql->rows("sis_history_events");
            $type = match ($failure) {
                "source" => ConcurrentModificationException::class,
                "authority" => AccessDeniedException::class,
                default => \RuntimeException::class,
            };
            $this->reject(fn() => $f->save(), $type);
            self::assertSame($before, $s->sql->rows("sis_history_events"));
            self::assertSame([], $s->sql->rows("sis_pell_overpayments"));
        }
    }

    public function testSchoolResponsibilityPendingWorkAndOldPaymentEvidenceCannotSupportAnAssessment(): void
    {
        $f = $this->fixture();
        $id = $f->cases[0];
        $f->g->f->save($id, 3, ['kind' => 'review_pell_error', 'discovered_on' => '2027-01-06',
            'reference' => 'FICTIONAL.PRIVATE.SCHOOL.ERROR', 'error_qualified' => true, 'qualified' => true,
            'completed' => false, 'completed_on' => null, 'completion_reference' => null,
            'completion_qualified' => false]);
        $this->reject(fn() => $f->save());
        $f->g->f->save($id, 4, ['kind' => 'withdraw_pell_error', 'qualified' => true]);
        $entries = $f->g->f->ledger->load($id)['definition']['pell_review']['payment_reconciliation']['entries'];
        foreach ($entries as &$entry) {
            unset($entry['voided_on']);
        }
        unset($entry);
        $payment = ['kind' => 'reconcile_pell', 'entries' => $entries, 'pending' => true,
            'pending_reference' => 'FICTIONAL.PRIVATE.PENDING', 'reference' => 'FICTIONAL.PRIVATE.COMPLETE',
            'qualified' => true];
        $f->g->f->save($id, 5, $payment);
        $this->reject(fn() => $f->save());
        $f->g->f->save($id, 6, array_replace($payment, ['pending' => false, 'pending_reference' => null]));
        $f->g->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-01-07T12:00:00Z');
        $this->reject(fn() => $f->save());
    }

    public function testHistoricalEvidenceReferencesCannotBeReplacedWithSelfConsistentInventedAmounts(): void
    {
        $f = $this->fixture([2000, 1000]);
        $f->save();
        $student = $f->g->f->sap->sap->aid->student;
        $sources = $f->service->show($student, 2026)["definition"]["sources"];
        $sources["members"][0]["observations"][0]["amount_minor"] = 1;
        $this->reject(
            fn() => $f->g->f->service->verifyOverpaymentSources($student, 2026, $sources),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
    }

    public function testOriginalReceiptSurvivesWithdrawalSourceAndExpiryWithoutRepeatingTheAssessment(): void
    {
        $f = $this->fixture();
        $student = $f->g->f->sap->sap->aid->student;
        $input = $f->input();
        $reason = "Fictional original assessment.";
        $r = $f->service->review($student, 2026, 0, $input, $reason);
        $confirm = fn() => $f->service->confirm(
            $student,
            2026,
            0,
            $input,
            $reason,
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $saved = $confirm();
        $f->save(1, ["kind" => "withdraw", "qualified" => true]);
        $f->update(3);
        $s = $f->g->f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify("+2 days");
        $events = $s->sql->rows("sis_history_events");
        self::assertSame($saved, $confirm());
        self::assertSame($events, $s->sql->rows("sis_history_events"));
    }
}
