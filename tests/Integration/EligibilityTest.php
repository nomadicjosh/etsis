<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\AccessDeniedException;
use PHPUnit\Framework\TestCase;
use Tests\Support\EligibilityFixture;

final class EligibilityTest extends TestCase
{
    private function fixture(): EligibilityFixture
    {
        require_once dirname(__DIR__) . "/Support/EligibilityFixture.php";
        return new EligibilityFixture();
    }

    public function testReviewedEvidencePreservesMoneyAndExposesOnlyAnOwnerSummary(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $money = [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ];
        $id = new EntityId($f->save()["id"]);
        $r = $f->service->show($id);
        self::assertTrue($r["sources_current"]);
        self::assertSame("clear", $r["summary"]["outcome"]);
        self::assertSame([], $r["blockers"]);
        $events = $s->sql->rows("sis_history_events");
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($id, "owner");
        self::assertArrayNotHasKey("definition", $owner);
        self::assertStringNotContainsString(
            "PRIVATE",
            json_encode($owner, JSON_THROW_ON_ERROR),
        );
        self::assertSame($events, $s->sql->rows("sis_history_events"));
        self::assertSame($money, [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ]);
    }

    private function reject(callable $action, string $exception): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($exception, $e);
            return;
        }
        self::fail("An invalid eligibility action succeeded.");
    }

    public function testUnknownFailedFutureAndUnqualifiedFindingsCannotClearButFollowUpCanBeRecorded(): void
    {
        $f = $this->fixture();
        foreach (["unknown", "not_satisfied", "future", "unqualified", "year"] as $kind) {
            $input = $f->input();
            if (in_array($kind, ["unknown", "not_satisfied"], true)) {
                $input["findings"]["education"]["status"] = $kind;
                if ($kind === "unknown") {
                    $input["findings"]["education"] = [
                        "status" => "unknown",
                        "reviewed_on" => null,
                        "reference" => null,
                    ];
                }
            } elseif ($kind === "future") {
                $input["findings"]["education"]["reviewed_on"] = "2027-01-01";
            } elseif ($kind === "unqualified") {
                $input["qualified"] = false;
            } else {
                $input["year"] = 2028;
            }
            $this->reject(
                fn() => $f->save(input: $input),
                \InvalidArgumentException::class,
            );
        }
        $input = $f->input();
        $input["outcome"] = "follow_up";
        $input["findings"]["education"] = [
            "status" => "unknown",
            "reviewed_on" => null,
            "reference" => null,
        ];
        $id = new EntityId($f->save(input: $input)["id"]);
        self::assertContains("education", $f->service->show($id)["blockers"]);
        $f->save($id, 1);
        self::assertSame("clear", $f->service->show($id)["summary"]["outcome"]);
        self::assertSame(
            "follow_up",
            $f->service->show($id, version: 1)["summary"]["outcome"],
        );
    }

    public function testSourceChangesRequireFreshReviewAndNeverRewriteEarlierEvidence(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save()["id"]);
        $before = $f->service->show($id)["definition"];
        $f->isir->receive(\Tests\Support\IsirFixture::source(2));
        self::assertFalse($f->service->show($id)["sources_current"]);
        self::assertSame($before, $f->service->show($id)["definition"]);
        $this->reject(
            fn() => $f->save($id, 1),
            \InvalidArgumentException::class,
        );
        $f->decide("reviewed", "reviewed");
        $f->save($id, 1);
        self::assertTrue($f->service->show($id)["sources_current"]);
        self::assertSame(
            $before,
            $f->service->show($id, version: 1)["definition"],
        );
        $f->sap->failAssessment();
        self::assertFalse($f->service->show($id)["sources_current"]);
        $this->reject(
            fn() => $f->save($id, 2),
            \InvalidArgumentException::class,
        );
    }

    public function testSapNoticeAndCoveredPeriodMustQualifyAndExceptionsCannotBypassThem(): void
    {
        $f = $this->fixture();
        $sapId = \Domain\Aid\Service\SapOutcomeLedger::studentId(
            $f->sap->sap->pursuit,
        );
        $sap = $f->sap->service->show($sapId);
        $f->sap->save($sapId, 2, [
            "kind" => "delivery_voided",
            "notice_id" => $sap["summary"]["notice_id"],
            "receipt_version" => 2,
            "occurred_on" => "2026-12-21",
        ]);
        $input = $f->input();
        $input["findings"]["sap_qualification"]["status"] = "documented_exception";
        $this->reject(
            fn() => $f->save(input: $input),
            \InvalidArgumentException::class,
        );
        $input["outcome"] = "follow_up";
        $id = new EntityId($f->save(input: $input)["id"]);
        self::assertContains("sap", $f->service->show($id)["blockers"]);
        $s = $f->sap->sap->aid->g->sis;
        $s->sql->update(
            "sis_terms",
            ["ends_on" => "2027-07-01"],
            ["id" => $f->sap->next->value],
        );
        $this->reject(
            fn() => $f->save($id, 1, $input),
            \InvalidArgumentException::class,
        );
    }

    public function testAcceptedRetryRetainsItsReceiptAfterCorrectionVoidAndExpiry(): void
    {
        $f = $this->fixture();
        $student = $f->sap->sap->aid->student;
        $input = $f->input();
        $reason = "Fictional review.";
        $r = $f->service->review(null, 0, $student, $input, $reason);
        $id = new EntityId($r["proposal"]["id"]);
        $confirm = fn() => $f->service->confirm(
            $id,
            0,
            $student,
            $input,
            $reason,
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $saved = $confirm();
        $f->save($id, 1);
        $f->save($id, 2, [
            "kind" => "void",
            "owner_message" => "A mistaken review was withdrawn.",
        ]);
        $s = $f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify("+2 hours");
        self::assertSame($saved, $confirm());
        self::assertTrue($f->service->show($id)["summary"]["voided"]);
        self::assertCount(3, $f->ledger->load($id)["history"]);
        $this->reject(
            fn() => $f->save($id, 2),
            \Domain\Shared\Exception\ConcurrentModificationException::class,
        );
    }

    public function testAuthorityOwnershipAndMandatoryAuditFencesFailAtomically(): void
    {
        foreach (["failure", "authority", "period", "owner", "expiry"] as $change) {
            $f = $this->fixture();
            $s = $f->sap->sap->aid->g->sis;
            $audit = new class ($s, $f->sap->next, $change) implements
                \Domain\Audit\Repository\AuditTrail
            {
                public function __construct(
                    private \SisFixture $s,
                    private EntityId $period,
                    private string $change,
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
                    if ($action !== "aid_eligibility.recorded") {
                        return;
                    }
                    if ($this->change === "failure") {
                        throw new \RuntimeException("Fictional audit failure.");
                    }
                    if ($this->change === "authority") {
                        $this->s->sql->execute(
                            "DELETE FROM sis_access_user_permissions WHERE user_id = ?",
                            [$actor->value],
                        );
                    }
                    if ($this->change === "period") {
                        $this->s->sql->update(
                            "sis_terms",
                            ["ends_on" => "2027-05-21"],
                            ["id" => $this->period->value],
                        );
                    }
                    if ($this->change === "owner") {
                        $this->s->sql->execute(
                            "UPDATE sis_persons SET owner_user_id = NULL",
                        );
                    }
                    if ($this->change === "expiry") {
                        $this->s->clock->time = $this->s->clock->time->modify(
                            "+20 minutes",
                        );
                    }
                }
            };
            $f->service = $f->make($audit);
            $before = $s->sql->rows("sis_history_events");
            $this->reject(fn() => $f->save(), \Throwable::class);
            self::assertSame($before, $s->sql->rows("sis_history_events"));
            self::assertSame([], $s->sql->rows("sis_aid_eligibility"));
        }
    }

    public function testChoicesContextPrivacyPermissionRevocationAndDamagedRouting(): void
    {
        $f = $this->fixture();
        $student = $f->sap->sap->aid->student;
        self::assertSame(
            $f->source->value,
            $f->service->choices($student, "isir", 2026)["items"][0]["id"],
        );
        self::assertNotEmpty(
            $f->service->choices($student, "terms", 2026)["items"],
        );
        self::assertNotEmpty(
            $f->service->choices($student, "pursuits", 2026)["items"],
        );
        $c = $f->service->context(
            $student,
            2026,
            $f->sap->sap->pursuit,
            $f->sap->next,
            $f->source,
        );
        self::assertSame(0, $c["version"]);
        $id = new EntityId($f->save()["id"]);
        self::assertSame(
            1,
            $f->service->context(
                $student,
                2026,
                $f->sap->sap->pursuit,
                $f->sap->next,
                $f->source,
            )["version"],
        );
        $s = $f->sap->sap->aid->g->sis;
        $f->sap->sap->aid->asOwner();
        self::assertCount(
            1,
            $f->service->index($student, mode: "owner")["items"],
        );
        $this->reject(
            fn() => $f->save($id, 1),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $s->access->actor = $s->user();
        $this->reject(
            fn() => $f->service->show($id, "owner"),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $f->sap->sap->aid->asStaff();
        $s->sql->update(
            "sis_aid_eligibility",
            ["status" => "follow_up"],
            ["id" => $id->value],
        );
        $this->reject(
            fn() => $f->service->show($id),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
    }
    public function testChangedEvidenceExpiredProofAndAlteredInputsCannotAcceptAnUnconfirmedProposal(): void
    {
        foreach (["evidence", "expiry", "input"] as $change) {
            $f = $this->fixture();
            $s = $f->sap->sap->aid->g->sis;
            $input = $f->input();
            $student = $f->sap->sap->aid->student;
            $r = $f->service->review(
                null,
                0,
                $student,
                $input,
                "Fictional review.",
            );
            if ($change === "evidence") {
                $f->decide("reviewed", "reviewed");
            }
            if ($change === "expiry") {
                $s->clock->time = $s->clock->time->modify("+20 minutes");
            }
            if ($change === "input") {
                $input["owner_message"] = "Changed after review.";
            }
            $before = $s->sql->rows("sis_history_events");
            $this->reject(
                fn() => $f->service->confirm(
                    new EntityId($r["proposal"]["id"]),
                    0,
                    $student,
                    $input,
                    "Fictional review.",
                    new EntityId($r["operation_id"]),
                    $r["review_token"],
                ),
                $change === "expiry"
                    ? \Domain\Shared\Exception\ConcurrentModificationException::class
                    : \Domain\Shared\Exception\ValidationException::class,
            );
            self::assertSame($before, $s->sql->rows("sis_history_events"));
            self::assertSame([], $s->sql->rows("sis_aid_eligibility"));
        }
    }

    public function testEveryReadDutyAlsoProtectsAnAcceptedRetryAndCaseDiscovery(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $student = $f->sap->sap->aid->student;
        $input = $f->input();
        $r = $f->service->review(
            null,
            0,
            $student,
            $input,
            "Fictional review.",
        );
        $id = new EntityId($r["proposal"]["id"]);
        $confirm = fn() => $f->service->confirm(
            $id,
            0,
            $student,
            $input,
            "Fictional review.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $confirm();
        $before = $s->sql->rows("sis_history_events");
        $duties = [
            "sis:aid:eligibility:read",
            "sis:student:read",
            "sis:isir:read",
            "sis:aid:sap:read",
        ];
        foreach ($duties as $duty) {
            $p = new EntityId(
                $s->sql->one("sis_access_permissions", ["name" => $duty])["id"],
            );
            $f->sap->sap->aid->g->roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $s->access->actor,
                $p,
                false,
            );
            $this->reject(
                $confirm,
                \Domain\Shared\Exception\AccessDeniedException::class,
            );
            $this->reject(
                fn() => $f->service->index($student),
                \Domain\Shared\Exception\AccessDeniedException::class,
            );
            $this->reject(
                fn() => $f->service->show($id),
                \Domain\Shared\Exception\AccessDeniedException::class,
            );
            $f->sap->sap->aid->g->roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $s->access->actor,
                $p,
                true,
            );
        }
        self::assertSame($before, $s->sql->rows("sis_history_events"));
    }
    public function testOnePeriodProbationDoesNotRequireAPlanButAnOfferedPlanNeedsOwnerAgreement(): void
    {
        require_once dirname(__DIR__) . '/Support/SapAppealFixture.php';
        require_once dirname(__DIR__) . '/Support/EligibilityFixture.php';
        foreach ([false, true] as $plan) {
            $appeal = new \Tests\Support\SapAppealFixture();
            $appeal->submit();
            $appeal->save($appeal->review($plan));
            $f = new EligibilityFixture($appeal->outcomes);
            $this->reject(fn() => $f->save(), \InvalidArgumentException::class);
            if ($plan) {
                $appeal->agree();
                $appeal->outcomes->sap->aid->asStaff();
            }
            $r = $appeal->show();
            $appeal->save(['kind' => 'delivery', 'notice_id' => $r['summary']['notice_id'],
                'channel' => 'email', 'matches_notice' => true, 'reference' => 'FICTIONAL.PRIVATE.NOTICE',
                'occurred_on' => '2026-12-21']);
            $id = new EntityId($f->save()['id']);
            $source = $f->service->show($id)['definition']['sources']['sap'];
            self::assertSame('probation', $source['outcome']);
            self::assertSame($plan, $source['plan_required']);
            self::assertSame($plan, $source['plan_active']);
            self::assertSame('clear', $f->service->show($id)['summary']['outcome']);
        }
    }

    public function testConfirmedReviewReadsBackWithoutRecording(): void
    {
        $f = $this->fixture();
        $sql = $f->sap->sap->aid->g->sis->sql;
        $input = $f->input();
        $student = $f->sap->sap->aid->student;
        $r = $f->service->review(null, 0, $student, $input, "Fictional qualified review.");
        $args = [new EntityId($r["proposal"]["id"]), 0, $student, $input, "Fictional qualified review.",
            new EntityId($r["operation_id"]), $r["review_token"]];
        $before = [$sql->rows("sis_audit"), $sql->rows("sis_history_events")];
        $this->reject(fn() => $f->service->confirmed(...$args), RecordNotFoundException::class);
        self::assertSame($before, [$sql->rows("sis_audit"), $sql->rows("sis_history_events")]);
        $saved = $f->service->confirm(...$args);
        $after = [$sql->rows("sis_audit"), $sql->rows("sis_history_events")];
        self::assertSame($saved, $f->service->confirmed(...$args));
        self::assertSame($after, [$sql->rows("sis_audit"), $sql->rows("sis_history_events")]);
        $changed = $args;
        $changed[4] = "Fictional different reason.";
        $this->reject(fn() => $f->service->confirmed(...$changed), AccessDeniedException::class);
    }
}
