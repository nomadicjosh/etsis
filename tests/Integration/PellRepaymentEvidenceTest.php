<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\PellRepaymentEvidence;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellOverpaymentFixture;

final class PellRepaymentEvidenceTest extends TestCase
{
    private function fixture(): PellOverpaymentFixture
    {
        require_once dirname(__DIR__) . "/Support/PellOverpaymentFixture.php";
        $f = new PellOverpaymentFixture();
        $f->save();
        $f->save(1, [
            "kind" => "notice",
            "id" => EntityId::generate()->value,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.WRITTEN.NOTICE",
            "dispatch_reference" => "FICTIONAL.DISPATCH",
            "channel" => "paper",
            "content_qualified" => true,
            "qualified" => true,
        ]);
        return $f;
    }

    private function plan(): array
    {
        return [
            "kind" => "repayment_plan",
            "id" => EntityId::generate()->value,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.ACTUAL.AGREEMENT",
            "qualified" => true,
            "principal_minor" => 3000,
            "resolution_start" => "2027-01-01",
            "resolve_by" => "2028-12-31",
            "schedule" => [
                ["due_on" => "2027-02-01", "amount_minor" => 1000],
                ["due_on" => "2027-03-01", "amount_minor" => 2000],
            ],
            "scope_qualified" => true,
            "agreement_qualified" => true,
            "balance_qualified" => true,
        ];
    }

    private function action(
        string $kind,
        string $plan,
        array $extra = [],
    ): array {
        return [
            "kind" => $kind,
            "id" => EntityId::generate()->value,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.ACTUAL.ACTION",
            "qualified" => true,
            "plan_id" => $plan,
        ] + $extra;
    }

    private function receipt(string $plan, int $amount = 1000): array
    {
        return $this->action("repayment_receipt", $plan, [
            "amount_minor" => $amount,
            "source_reference" => EntityId::generate()->value,
            "cash_reference" => "FICTIONAL.PRIVATE.SETTLED.CASH",
            "settled_qualified" => true,
            "replaces_id" => null,
        ]);
    }

    private function student(PellOverpaymentFixture $f): EntityId
    {
        return $f->g->f->sap->sap->aid->student;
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
        self::fail("Invalid repayment evidence was accepted.");
    }

    public function testAgreementFreezesItsBasisAndScheduleWithoutPostingCashOrChangingOriginalFinancialFacts(): void
    {
        $f = $this->fixture();
        $s = $f->g->f->sap->sap->aid->g->sis;
        $before = $f->service->show($this->student($f), 2026)["definition"];
        $events = $s->sql->rows("sis_history_events");
        $money = [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ];
        $plan = $this->plan();
        $f->save(2, $plan);
        $after = $f->service->show($this->student($f), 2026);
        $actual = $after["definition"]["repayments"][0];
        self::assertSame(2, $actual["basis"]["version"]);
        self::assertSame(
            LedgerSchema::hash($before),
            $actual["basis"]["source_hash"],
        );
        self::assertSame(
            LedgerSchema::hash($plan["schedule"]),
            LedgerSchema::hash($actual["schedule"]),
        );
        self::assertSame($before["result"], $after["definition"]["result"]);
        self::assertSame($before["notices"], $after["definition"]["notices"]);
        self::assertTrue($after["notices"][0]["assessment_current"]);
        self::assertSame(
            $events,
            array_slice($s->sql->rows("sis_history_events"), 0, count($events)),
        );
        self::assertSame($money, [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ]);
    }

    public function testQualifiedScopeStudentAgreementBalanceAndExactScheduleAreRequired(): void
    {
        $f = $this->fixture();
        $plan = $this->plan();
        foreach (
            [
                "qualified",
                "scope_qualified",
                "agreement_qualified",
                "balance_qualified",
            ] as $flag
        ) {
            $this->reject(
                fn() => $f->save(2, array_replace($plan, [$flag => false])),
            );
        }
        foreach (
            [
                ["principal_minor" => 3001],
                ["resolve_by" => "2029-01-02"],
                ["resolution_start" => "2027-01-07"],
                ["on" => "2027-01-07"],
                [
                    "schedule" => [
                        ["due_on" => "2027-01-05", "amount_minor" => 3000],
                    ],
                ],
                [
                    "schedule" => [
                        ["due_on" => "2029-01-01", "amount_minor" => 3000],
                    ],
                ],
                [
                    "schedule" => [
                        ["due_on" => "2027-02-01", "amount_minor" => 1000],
                    ],
                ],
            ] as $change
        ) {
            $this->reject(fn() => $f->save(2, array_replace($plan, $change)));
        }
        $f->save(
            2,
            array_replace($plan, [
                "principal_minor" => 2000,
                "schedule" => [
                    ["due_on" => "2027-02-01", "amount_minor" => 2000],
                ],
            ]),
        );
        self::assertSame(
            2000,
            $f->service->show($this->student($f), 2026)["definition"][
                "repayments"
            ][0]["principal_minor"],
        );
    }

    public function testSettledReceiptsAndLinkedCorrectionsRemainSeparateFromProgramReturnsAndOriginalAmounts(): void
    {
        $f = $this->fixture();
        $plan = $this->plan();
        $f->save(2, $plan);
        $receipt = $this->receipt($plan["id"]);
        $f->save(3, $receipt);
        $this->reject(fn() => $f->save(4, $this->receipt($plan["id"], 2001)));
        $this->reject(
            fn() => $f->save(
                4,
                array_replace($receipt, [
                    "id" => EntityId::generate()->value,
                    "source_reference" =>
                        " " . $receipt["source_reference"] . " ",
                ]),
            ),
        );
        $f->save(4, [
            "kind" => "void_pell_receipt",
            "id" => EntityId::generate()->value,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.RECEIPT.CORRECTION",
            "qualified" => true,
            "receipt_id" => $receipt["id"],
        ]);
        $this->reject(
            fn() => $f->save(
                5,
                array_replace($receipt, ["id" => EntityId::generate()->value]),
            ),
        );
        $replacement = array_replace($receipt, [
            "id" => EntityId::generate()->value,
            "amount_minor" => 500,
            "replaces_id" => $receipt["id"],
        ]);
        $f->save(5, $replacement);
        $view = $f->service->show($this->student($f), 2026);
        $state = PellRepaymentEvidence::state(
            $view["definition"]["repayments"],
        );
        self::assertSame(500, $state["plans"][$plan["id"]]["received_minor"]);
        self::assertTrue($state["receipts"][$receipt["id"]]["voided"]);
        self::assertSame(
            1000,
            $state["receipts"][$receipt["id"]]["definition"]["amount_minor"],
        );
        self::assertSame(3000, $view["definition"]["result"]["review_minor"]);
        self::assertSame(0, $view["definition"]["result"]["returned_minor"]);
    }

    public function testAgreementReviewAndVoidsNeverRestartTheOriginalResolutionPeriod(): void
    {
        $f = $this->fixture();
        $plan = $this->plan();
        $f->save(2, $plan);
        $this->reject(fn() => $f->save(3, $this->plan()));
        $f->save(
            3,
            $this->action("repayment_review", $plan["id"], [
                "outcome" => "not_performing",
            ]),
        );
        $f->save(
            4,
            $this->action("repayment_review", $plan["id"], [
                "outcome" => "ended",
            ]),
        );
        $this->reject(
            fn() => $f->save(
                5,
                array_replace($this->plan(), [
                    "resolution_start" => "2027-01-02",
                ]),
            ),
        );
        $f->save(5, $this->action("void_pell_plan", $plan["id"]));
        $this->reject(
            fn() => $f->save(
                6,
                array_replace($this->plan(), [
                    "resolution_start" => "2027-01-02",
                ]),
            ),
        );
        $f->save(6, $this->plan());
        $view = $f->service->show($this->student($f), 2026);
        self::assertCount(2, $view["repayments"]);
        self::assertTrue($view["repayments"][0]["voided"]);
        self::assertSame("ended", $view["repayments"][0]["status"]);
    }

    public function testOriginalNoticeAndConsideredObjectionsAreRequiredOnlyAtActualAgreementCreation(): void
    {
        $f = $this->fixture();
        $definition = $f->service->show($this->student($f), 2026)['definition'];
        $notice = $definition['notices'][0];
        $objection = [
            "kind" => "objection",
            "id" => EntityId::generate()->value,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.OBJECTION",
            "qualified" => true,
            "notice_id" => $notice["id"],
        ];
        $f->save(2, $objection);
        $this->reject(fn() => $f->save(3, $this->plan()));
        $consider = [
            "kind" => "consider",
            "id" => EntityId::generate()->value,
            "on" => "2027-01-06",
            "reference" => "FICTIONAL.PRIVATE.CONSIDERATION",
            "qualified" => true,
            "notice_id" => $notice["id"],
            "objection_id" => $objection["id"],
            "outcome" => "unwarranted",
            "information_qualified" => true,
        ];
        $f->save(3, $consider);
        $plan = $this->plan();
        $f->save(4, $plan);
        $f->save(
            5,
            array_replace($consider, [
                "id" => EntityId::generate()->value,
                "outcome" => "warranted",
            ]),
        );
        $f->save(6, $this->receipt($plan["id"]));
        self::assertCount(
            1,
            $f->service->show($this->student($f), 2026)["repayments"][0][
                "receipts"
            ],
        );
    }

    public function testStaleWithdrawnAndVoidedSourcesRetainActualRepaymentFollowUp(): void
    {
        $f = $this->fixture();
        $plan = $this->plan();
        $f->save(2, $plan);
        $f->update(3);
        $this->reject(
            fn() => $f->save(3, $this->plan()),
            ConcurrentModificationException::class,
        );
        $f->save(3, ["kind" => "withdraw", "qualified" => true]);
        $f->save(4, $this->action("void_pell_plan", $plan["id"]));
        $f->save(5, $this->receipt($plan["id"]));
        $f->save(
            6,
            $this->action("repayment_review", $plan["id"], [
                "outcome" => "not_performing",
            ]),
        );
        $view = $f->service->show($this->student($f), 2026);
        self::assertTrue($view["summary"]["withdrawn"]);
        self::assertFalse($view["sources_current"]);
        self::assertCount(1, $view["repayments"][0]["receipts"]);
    }

    public function testOwnerSummariesAndEveryActionRequireCurrentFinancialAuthority(): void
    {
        $f = $this->fixture();
        $plan = $this->plan();
        $f->save(2, $plan);
        $f->save(3, $this->receipt($plan["id"]));
        $f->g->f->sap->sap->aid->asOwner();
        $view = $f->service->show($this->student($f), 2026, "owner");
        self::assertSame(
            "agreement_recorded",
            $view["repayments"][0]["status"],
        );
        foreach (
            [
                "PRIVATE",
                "principal_minor",
                "received_minor",
                "cash_reference",
                "resolution_start",
            ] as $text
        ) {
            self::assertStringNotContainsString(
                $text,
                json_encode($view, JSON_THROW_ON_ERROR),
            );
        }
        $this->reject(
            fn() => $f->save(4, $this->receipt($plan["id"])),
            AccessDeniedException::class,
        );
        $f->g->f->sap->sap->aid->asStaff();
        $s = $f->g->f->sap->sap->aid->g->sis;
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
        $this->reject(
            fn() => $f->save(
                4,
                $this->action("repayment_review", $plan["id"], [
                    "outcome" => "ended",
                ]),
            ),
            AccessDeniedException::class,
        );
    }

    public function testOriginalAgreementRetrySurvivesLaterEvidenceWithdrawalAndExpiry(): void
    {
        $f = $this->fixture();
        $plan = $this->plan();
        $student = $this->student($f);
        $review = $f->service->review(
            $student,
            2026,
            2,
            $plan,
            "Fictional actual agreement.",
        );
        $confirm = fn() => $f->service->confirm(
            $student,
            2026,
            2,
            $plan,
            "Fictional actual agreement.",
            new EntityId($review["operation_id"]),
            $review["review_token"],
        );
        $saved = $confirm();
        $f->save(3, ["kind" => "withdraw", "qualified" => true]);
        $s = $f->g->f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify("+2 days");
        $f->update(3);
        $events = $s->sql->rows("sis_history_events");
        self::assertSame($saved, $confirm());
        self::assertSame($events, $s->sql->rows("sis_history_events"));
    }

    public function testFinalSourceAuthorityAndAuditFailuresRollBackTheAgreementReceiptAndHeader(): void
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
            $this->reject(
                fn() => $f->save(2, $this->plan()),
                match ($failure) {
                    "source" => ConcurrentModificationException::class,
                    "authority" => AccessDeniedException::class,
                    default => \RuntimeException::class,
                },
            );
            self::assertSame($before, [
                $s->sql->rows("sis_history_events"),
                $s->sql->rows("sis_history_operations"),
                $s->sql->rows("sis_pell_overpayments"),
            ]);
        }
    }

    public function testPriorStudentCashLimitsAReplacementAgreementAndCannotBeDemandedAgain(): void
    {
        $f = $this->fixture();
        $plan = $this->plan();
        $f->save(2, $plan);
        $receipt = $this->receipt($plan['id']);
        $f->save(3, $receipt);
        $f->save(4, $this->action('repayment_review', $plan['id'], ['outcome' => 'ended']));
        $this->reject(fn() => $f->save(5, $this->plan()));
        $replacement = array_replace($this->plan(), ['principal_minor' => 2000,
            'schedule' => [['due_on' => '2027-02-01', 'amount_minor' => 2000]]]);
        $f->save(5, $replacement);
        $duplicate = array_replace($this->receipt($replacement['id']), [
            'source_reference' => ' ' . $receipt['source_reference'] . ' ',
        ]);
        $this->reject(fn() => $f->save(6, $duplicate));
        $notice = $f->service->show($this->student($f), 2026)['definition']['notices'][0];
        $f->save(6, ['kind' => 'void_notice', 'id' => EntityId::generate()->value, 'on' => '2027-01-06',
            'reference' => 'FICTIONAL.PRIVATE.OLD.NOTICE.VOID', 'qualified' => true, 'notice_id' => $notice['id']]);
        $this->reject(fn() => $f->save(7, ['kind' => 'notice', 'id' => EntityId::generate()->value,
            'on' => '2027-01-06', 'reference' => 'FICTIONAL.PRIVATE.NEW.DEMAND',
            'dispatch_reference' => 'FICTIONAL.NEW.DISPATCH', 'channel' => 'paper',
            'content_qualified' => true, 'qualified' => true]));
        $f->save(7, $this->receipt($replacement['id'], 2000));
        $view = $f->service->show($this->student($f), 2026);
        $state = PellRepaymentEvidence::state($view['definition']['repayments']);
        self::assertSame(3000, array_sum(array_column($state['plans'], 'received_minor')));
        self::assertSame(0, $view['definition']['result']['returned_minor']);
    }

    public function testLeapDayResolutionLimitAndForgedOriginalAgreementBasisAreRejected(): void
    {
        $f = $this->fixture();
        $review = $f->service->review(
            $this->student($f),
            2026,
            2,
            $this->plan(),
            "Fictional checked agreement.",
        );
        $d = $review["proposal"]["definition"];
        $rows = $d["repayments"];
        $rows[0]["on"] = $rows[0]["resolution_start"] = "2028-02-29";
        $rows[0]["resolve_by"] = "2030-02-28";
        $rows[0]["schedule"] = [
            ["due_on" => "2030-02-28", "amount_minor" => 3000],
        ];
        self::assertCount(1, PellRepaymentEvidence::state($rows)["plans"]);
        $rows[0]["resolve_by"] = "2030-03-01";
        $this->reject(fn() => PellRepaymentEvidence::state($rows));
        $d["repayments"][0]["basis"]["source_hash"] = str_repeat("a", 64);
        $s = $f->g->f->sap->sap->aid->g->sis;
        $f->ledger->record(
            new EntityId($review["proposal"]["id"]),
            $d,
            2,
            str_repeat("b", 64),
            str_repeat("c", 64),
            new EventContext(
                $s->access->actor,
                $s->clock->now(),
                EntityId::generate(),
                reason: "Fictional forged agreement source.",
            ),
        );
        $this->reject(
            fn() => $f->ledger->load(new EntityId($review["proposal"]["id"])),
        );
    }
}
