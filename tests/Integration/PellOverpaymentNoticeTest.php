<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\PellOverpaymentRules;
use Domain\Aid\ValueObject\PellOverpaymentNotices;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellOverpaymentFixture;

final class PellOverpaymentNoticeTest extends TestCase
{
    private function fixture(int $amount = 3000): PellOverpaymentFixture
    {
        require_once dirname(__DIR__) . "/Support/PellOverpaymentFixture.php";
        $f = new PellOverpaymentFixture([$amount]);
        $f->save();
        return $f;
    }

    private function notice(): array
    {
        return [
            "kind" => "notice",
            "id" => EntityId::generate()->value,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.APPROVED.WRITTEN.NOTICE",
            "dispatch_reference" => EntityId::generate()->value,
            "channel" => "electronic",
            "content_qualified" => true,
            "qualified" => true,
        ];
    }

    private function action(
        string $kind,
        string $notice,
        array $fields = [],
    ): array {
        return [
            "kind" => $kind,
            "id" => EntityId::generate()->value,
            "notice_id" => $notice,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.EXTERNAL.ACTION",
            "qualified" => true,
        ] + $fields;
    }

    private function reject(
        callable $action,
        string $type = \InvalidArgumentException::class,
    ): void {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail("Unsupported notice evidence was accepted.");
    }

    public function testActualNoticePinsItsAssessmentAndAmountWithoutChangingMoneyOrEarlierProtectedFacts(): void
    {
        $f = $this->fixture();
        $s = $f->g->f->sap->sap->aid->g->sis;
        $student = $f->g->f->sap->sap->aid->student;
        $before = $f->service->show($student, 2026);
        $events = $s->sql->rows("sis_history_events");
        $money = [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ];
        $input = $this->notice();
        $f->save(1, $input);
        $view = $f->service->show($student, 2026);
        $notice = $view["definition"]["notices"][0];
        self::assertSame(3000, $notice["amount_minor"]);
        self::assertSame(1, $notice["basis"]["version"]);
        self::assertSame(
            LedgerSchema::hash($before["definition"]),
            $notice["basis"]["source_hash"],
        );
        self::assertSame([], $notice["actions"]);
        self::assertSame(
            $events,
            array_slice($s->sql->rows("sis_history_events"), 0, count($events)),
        );
        self::assertSame($money, [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ]);
        self::assertSame(
            $before["definition"],
            $f->service->show($student, 2026, version: 1)["definition"],
        );
        self::assertTrue($view["sources_current"]);
    }

    public function testDeliveryObjectionsAndReconsiderationRetainEarlierDecisionsWithoutChangingTheAmount(): void
    {
        $f = $this->fixture();
        $n = $this->notice();
        $f->save(1, $n);
        $f->save(
            2,
            $this->action("delivery", $n["id"], ["outcome" => "failed"]),
        );
        $f->save(
            3,
            $this->action("delivery", $n["id"], ["outcome" => "delivered"]),
        );
        $objection = $this->action("objection", $n["id"]);
        $f->save(4, $objection);
        $decision = $this->action("consider", $n["id"], [
            "objection_id" => $objection["id"],
            "outcome" => "unwarranted",
            "information_qualified" => true,
        ]);
        $f->save(5, $decision);
        $f->save(
            6,
            array_replace($decision, [
                "id" => EntityId::generate()->value,
                "outcome" => "warranted",
            ]),
        );
        $view = $f->service->show($f->g->f->sap->sap->aid->student, 2026);
        $actions = $view["definition"]["notices"][0]["actions"];
        self::assertCount(5, $actions);
        self::assertSame("unwarranted", $actions[3]["outcome"]);
        self::assertSame("warranted", $actions[4]["outcome"]);
        self::assertSame(
            "warranted",
            $view["notices"][0]["objections"][0]["outcome"],
        );
        self::assertSame(3000, $view["definition"]["result"]["review_minor"]);
        self::assertSame("repayment_review", $view["summary"]["status"]);
        $f->save(7, $this->action('void_notice', $n['id']));
        $this->reject(fn() => $f->save(8, $this->notice()));
    }

    public function testStaleOrWithdrawnAssessmentBlocksNewNoticesButStillAcceptsActualFollowUpEvidence(): void
    {
        $f = $this->fixture();
        $n = $this->notice();
        $f->save(1, $n);
        $f->update(3);
        $this->reject(
            fn() => $f->save(2, $this->notice()),
            ConcurrentModificationException::class,
        );
        $f->save(2, ["kind" => "withdraw", "qualified" => true]);
        $context = $f->service->procedureContext(
            $f->g->f->sap->sap->aid->student,
            2026,
        );
        self::assertFalse($context["sources_current"]);
        $objection = $this->action("objection", $n["id"]);
        $f->save(3, $objection);
        $f->save(
            4,
            $this->action("consider", $n["id"], [
                "objection_id" => $objection["id"],
                "outcome" => "warranted",
                "information_qualified" => true,
            ]),
        );
        $f->save(5, $this->action("void_notice", $n["id"]));
        $view = $f->service->show($f->g->f->sap->sap->aid->student, 2026);
        self::assertTrue($view["summary"]["withdrawn"]);
        self::assertTrue($view["notices"][0]["voided"]);
        self::assertCount(3, $view["definition"]["notices"][0]["actions"]);
    }

    public function testQualificationChronologyAndActualObjectionBindingsAreRequired(): void
    {
        $f = $this->fixture();
        $n = $this->notice();
        foreach (["content_qualified", "qualified"] as $flag) {
            $this->reject(
                fn() => $f->save(1, array_replace($n, [$flag => false])),
            );
        }
        foreach (["2027-01-05", "2027-01-07"] as $date) {
            $this->reject(
                fn() => $f->save(1, array_replace($n, ["on" => $date])),
            );
        }
        $f->save(1, $n);
        $this->reject(fn() => $f->save(2, $this->notice()));
        $this->reject(
            fn() => $f->save(
                2,
                $this->action("delivery", $n["id"], ["outcome" => "sent"]),
            ),
        );
        $this->reject(
            fn() => $f->save(
                2,
                $this->action("consider", $n["id"], [
                    "objection_id" => EntityId::generate()->value,
                    "outcome" => "unwarranted",
                    "information_qualified" => true,
                ]),
            ),
        );
        $objection = $this->action("objection", $n["id"]);
        $f->save(2, $objection);
        $this->reject(
            fn() => $f->save(
                3,
                $this->action("consider", $n["id"], [
                    "objection_id" => $objection["id"],
                    "outcome" => "unwarranted",
                    "information_qualified" => false,
                ]),
            ),
        );
        $this->reject(fn() => $f->save(3, $objection));
    }

    public function testSmallOriginalAndFullyReturnedAssessmentsCannotBeTurnedIntoRepaymentNotices(): void
    {
        foreach ([[2499, 0], [3000, 3000]] as [$amount, $returned]) {
            require_once dirname(__DIR__) . "/Support/PellOverpaymentFixture.php";
            $f = new PellOverpaymentFixture([$amount], $returned);
            $f->save();
            $this->reject(fn() => $f->save(1, $this->notice()));
        }
    }

    public function testNoticeVoidsAndReassessmentPreserveEarlierReferencesAndForbidHistoryRewriting(): void
    {
        $f = $this->fixture();
        $n = $this->notice();
        $f->save(1, $n);
        $f->save(2, $this->action("void_notice", $n["id"]));
        $this->reject(
            fn() => $f->save(3, $this->action("void_notice", $n["id"])),
        );
        $f->save(3);
        $duplicate = array_replace($this->notice(), [
            "dispatch_reference" => " " . $n["dispatch_reference"] . " ",
        ]);
        $this->reject(fn() => $f->save(4, $duplicate));
        $f->save(4, $this->notice());
        $student = $f->g->f->sap->sap->aid->student;
        $before = $f->service->show($student, 2026)["definition"];
        self::assertCount(2, $before["notices"]);
        self::assertSame($n["reference"], $before["notices"][0]["reference"]);
        $after = $before;
        $after["notices"][0]["reference"] = "FICTIONAL.REWRITTEN";
        $this->reject(
            fn() => PellOverpaymentRules::transition($before, $after),
        );
        $after = $before;
        array_shift($after["notices"]);
        $this->reject(
            fn() => PellOverpaymentRules::transition($before, $after),
        );
        $objection = $this->action('objection', $n['id']);
        $f->save(5, $objection);
        $f->save(6, $this->action('consider', $n['id'], [
            'objection_id' => $objection['id'], 'outcome' => 'warranted', 'information_qualified' => true,
        ]));
        $later = $f->service->show($student, 2026)['definition'];
        self::assertSame($before['notices'][1], $later['notices'][1]);
        self::assertCount(3, $later['notices'][0]['actions']);
    }

    public function testOwnersReceiveCuratedNoticeAndObjectionStatusWithoutPrivateEvidenceOrFinancialAmounts(): void
    {
        $f = $this->fixture();
        $n = $this->notice();
        $f->save(1, $n);
        $f->save(2, $this->action("objection", $n["id"]));
        $f->g->f->sap->sap->aid->asOwner();
        $student = $f->g->f->sap->sap->aid->student;
        $view = $f->service->show($student, 2026, "owner");
        self::assertSame(
            "pending",
            $view["notices"][0]["objections"][0]["outcome"],
        );
        self::assertSame([], $view["notices"][0]["deliveries"]);
        $json = json_encode($view, JSON_THROW_ON_ERROR);
        foreach (
            [
                "PRIVATE",
                "amount_minor",
                "source_hash",
                "dispatch_reference",
                "information_qualified",
            ] as $text
        ) {
            self::assertStringNotContainsString($text, $json);
        }
        $this->reject(
            fn() => $f->service->procedureContext($student, 2026),
            AccessDeniedException::class,
        );
        $this->reject(
            fn() => $f->save(
                3,
                $this->action("delivery", $n["id"], ["outcome" => "delivered"]),
            ),
            AccessDeniedException::class,
        );
    }

    public function testOriginalNoticeRetrySurvivesSourcesWithdrawalAndExpiryButRequiresCurrentFinanceAuthority(): void
    {
        $f = $this->fixture();
        $s = $f->g->f->sap->sap->aid->g->sis;
        $student = $f->g->f->sap->sap->aid->student;
        $n = $this->notice();
        $r = $f->service->review(
            $student,
            2026,
            1,
            $n,
            "Fictional actual written notice.",
        );
        $confirm = fn() => $f->service->confirm(
            $student,
            2026,
            1,
            $n,
            "Fictional actual written notice.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $saved = $confirm();
        $f->save(2, ["kind" => "withdraw", "qualified" => true]);
        $f->update(3);
        $s->clock->time = $s->clock->time->modify("+2 days");
        $events = $s->sql->rows("sis_history_events");
        self::assertSame($saved, $confirm());
        self::assertSame($events, $s->sql->rows("sis_history_events"));
        $p = new EntityId(
            $s->sql->one("sis_access_permissions", [
                "name" => "sis:finance:post",
            ])["id"],
        );
        $f->g->f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            $p,
            false,
        );
        $this->reject($confirm, AccessDeniedException::class);
    }

    public function testFinalSourceDutyAndAuditFailuresRollBackTheNoticeEventReceiptAndHeader(): void
    {
        foreach (["source", "authority", "audit"] as $failure) {
            $f = $this->fixture();
            $s = $f->g->f->sap->sap->aid->g->sis;
            $before = [
                $s->sql->rows("sis_history_events"),
                $s->sql->rows("sis_history_operations"),
                $s->sql->rows("sis_pell_overpayments"),
            ];
            $f->service = $f->make(
                new class ($f, $failure) implements AuditTrail {
                    public function __construct(
                        private PellOverpaymentFixture $f,
                        private string $failure,
                    ) {
                    }
                    public function forSubject(EntityId $subject): array
                    {
                        return [];
                    }
                    public function record(
                        EntityId $actor,
                        string $action,
                        EntityId $subject,
                    ): void {
                        if ($action !== "pell_overpayment.recorded") {
                            return;
                        }
                        if ($this->failure === "source") {
                            $this->f->update(3);
                        } elseif ($this->failure === "authority") {
                            $s = $this->f->g->f->sap->sap->aid->g->sis;
                            $p = new EntityId(
                                $s->sql->one("sis_access_permissions", [
                                    "name" => "sis:finance:post",
                                ])["id"],
                            );
                            $this->f->g->f->sap->sap->aid->g->roles->assign(
                                GrantKind::UserPermission,
                                $actor,
                                $p,
                                false,
                            );
                        } else {
                            throw new \RuntimeException(
                                "Fictional unavailable audit.",
                            );
                        }
                    }
                },
            );
            $type = match ($failure) {
                "source" => ConcurrentModificationException::class,
                "authority" => AccessDeniedException::class,
                default => \RuntimeException::class,
            };
            $this->reject(fn() => $f->save(1, $this->notice()), $type);
            self::assertSame($before, [
                $s->sql->rows("sis_history_events"),
                $s->sql->rows("sis_history_operations"),
                $s->sql->rows("sis_pell_overpayments"),
            ]);
        }
    }

    public function testReplayRejectsAForgedNoticeBasisEvenWithSelfConsistentAmountsAndValidPayloadProtection(): void
    {
        $f = $this->fixture();
        $s = $f->g->f->sap->sap->aid->g->sis;
        $student = $f->g->f->sap->sap->aid->student;
        $view = $f->service->show($student, 2026);
        $record = $f->ledger->load(new EntityId($view["id"]));
        $d = PellOverpaymentNotices::apply(
            $view["definition"],
            $this->notice(),
            [
                "version" => 1,
                "event_id" => $record["history"][0]["event_id"],
                "source_hash" => str_repeat("a", 64),
            ],
            "2027-01-06",
        );
        $f->ledger->record(
            new EntityId($view["id"]),
            $d,
            1,
            str_repeat("b", 64),
            str_repeat("c", 64),
            new EventContext(
                $s->access->actor,
                $s->clock->now(),
                EntityId::generate(),
                reason: "Fictional forged notice basis.",
            ),
        );
        $this->reject(fn() => $f->ledger->load(new EntityId($view["id"])));
    }
}
