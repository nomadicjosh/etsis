<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\PellAwardLedger;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellAwardFixture;

final class PellAwardTest extends TestCase
{
    private function fixture(): PellAwardFixture
    {
        require_once dirname(__DIR__) . "/Support/PellAwardFixture.php";
        return new PellAwardFixture();
    }

    private function refuses(
        callable $work,
        string $type = \InvalidArgumentException::class,
    ): void {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail("An invalid Pell authorization succeeded.");
    }

    public function testActualAuthorizationReservesExactMoneyAndPreservesOriginalProtectedSources(): void
    {
        $f = $this->fixture();
        $s = $f->f->sap->sap->aid->g->sis;
        $before = $s->sql->rows("sis_history_events");
        $money = [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ];
        $saved = $f->save();
        $view = $f->service->show($f->f->sap->sap->aid->student, 2026);
        self::assertSame(1, $saved["version"]);
        self::assertSame("authorized", $view["summary"]["status"]);
        self::assertSame(369750, $view["summary"]["reserved_minor"]);
        self::assertTrue($view["sources_current"]);
        self::assertSame(
            $before,
            array_slice($s->sql->rows("sis_history_events"), 0, count($before)),
        );
        self::assertSame($money, [
            $s->sql->rows("sis_student_accounts"),
            $s->sql->rows("sis_journals"),
        ]);
        self::assertCount(1, $s->sql->rows("sis_pell_awards"));
    }

    public function testEveryQualificationExactCeilingSourceVersionAndDistinctSelectionAreRequired(): void
    {
        $f = $this->fixture();
        $student = $f->f->sap->sap->aid->student;
        $changes = [];
        foreach (
            [
                "scope_qualified",
                "funding_qualified",
                "duplicate_qualified",
                "qualified",
            ] as $flag
        ) {
            $changes[] = array_replace($f->input(), [$flag => false]);
        }
        $changes[] = $f->input(369751);
        $changes[] = $f->input(0);
        $duplicate = $f->input();
        $duplicate["periods"][] = $duplicate["periods"][0];
        $changes[] = $duplicate;
        $bad = $f->input();
        $bad["periods"][0]["amount_minor"] = 1.5;
        $changes[] = $bad;
        foreach ($changes as $input) {
            $this->refuses(
                fn() => $f->service->review(
                    $student,
                    2026,
                    0,
                    $input,
                    "Fictional decision.",
                ),
            );
        }
        $this->refuses(
            fn() => $f->service->review(
                $student,
                2026,
                1,
                $f->input(),
                "Fictional decision.",
            ),
            ConcurrentModificationException::class,
        );
        $this->refuses(
            fn() => $f->service->review(
                $student,
                2027,
                0,
                $f->input(),
                "Fictional decision.",
            ),
        );
        self::assertSame(0, $f->service->show($student, 2026)["version"]);
    }

    public function testAmendCancelAndHistoricalOwnerResultsPreserveTheOriginalDecisionAndPrivateSources(): void
    {
        $f = $this->fixture();
        $s = $f->f->sap->sap->aid->g->sis;
        $student = $f->f->sap->sap->aid->student;
        $f->save();
        $original = $f->service->show($student, 2026)["definition"];
        $f->save(1, $f->input(10000));
        $f->save(2, ["kind" => "cancel", "qualified" => true]);
        self::assertSame(
            $original,
            $f->service->show($student, 2026, version: 1)["definition"],
        );
        $s->access->actor = $f->f->sap->sap->aid->owner;
        $view = $f->service->show($student, 2026, "owner");
        self::assertSame("cancelled", $view["summary"]["status"]);
        self::assertSame(0, $view["summary"]["reserved_minor"]);
        self::assertSame(
            10000,
            $view["summary"]["periods"][0]["authorized_minor"],
        );
        $encoded = json_encode($view, JSON_THROW_ON_ERROR);
        foreach (
            [
                "PRIVATE",
                "definition",
                "11111111",
                "event_id",
                "source_hash",
                "reason",
                "actor_id",
            ] as $hidden
        ) {
            self::assertStringNotContainsString($hidden, $encoded);
        }
        self::assertSame(
            369750,
            $f->service->show($student, 2026, "owner", 1)["summary"][
                "reserved_minor"
            ],
        );
        $s->access->actor = EntityId::generate();
        $this->refuses(
            fn() => $f->service->show($student, 2026, "owner"),
            AccessDeniedException::class,
        );
    }

    public function testAcceptedRetryReturnsItsOriginalOutcomeAfterCancellationSourceVoidAndExpiry(): void
    {
        $f = $this->fixture();
        $s = $f->f->sap->sap->aid->g->sis;
        $student = $f->f->sap->sap->aid->student;
        $input = $f->input();
        $r = $f->service->review(
            $student,
            2026,
            0,
            $input,
            "Fictional decision.",
        );
        $confirm = fn() => $f->service->confirm(
            $student,
            2026,
            0,
            $input,
            "Fictional decision.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $saved = $confirm();
        $f->save(1, ["kind" => "cancel", "qualified" => true]);
        $f->f->save($f->caseId, 1, [
            "kind" => "void",
            "owner_message" => "Fictional replacement review required.",
        ]);
        $s->clock->time = $s->clock->time->modify("+2 days");
        $f->institution->settings["participation_reference"] = "FICTIONAL.PRIVATE.CHANGED";
        $before = $s->sql->rows("sis_history_events");
        self::assertSame($saved, $confirm());
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        $altered = $input;
        $altered["reference"] = "FICTIONAL.PRIVATE.OTHER";
        $this->refuses(
            fn() => $f->service->confirm(
                $student,
                2026,
                0,
                $altered,
                "Fictional decision.",
                new EntityId($r["operation_id"]),
                $r["review_token"],
            ),
            AccessDeniedException::class,
        );
        $permission = $s->sql->one("sis_access_permissions", [
            "name" => "sis:aid:award",
        ]);
        $f->f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission["id"]),
            false,
        );
        $this->refuses($confirm, AccessDeniedException::class);
    }

    public function testChangedSourcePolicyOrCurrentAuthorityCannotAcceptAReviewedDraft(): void
    {
        $f = $this->fixture();
        $student = $f->f->sap->sap->aid->student;
        $input = $f->input();
        $r = $f->service->review(
            $student,
            2026,
            0,
            $input,
            "Fictional decision.",
        );
        $f->institution->settings["participation_reference"] = "FICTIONAL.PRIVATE.CHANGED";
        $this->refuses(
            fn() => $f->service->confirm(
                $student,
                2026,
                0,
                $input,
                "Fictional decision.",
                new EntityId($r["operation_id"]),
                $r["review_token"],
            ),
            \InvalidArgumentException::class,
        );
        self::assertSame(0, $f->service->show($student, 2026)["version"]);
        $f->f->save($f->caseId, 1, $f->eligibilityInput);
        $this->refuses(
            fn() => $f->service->review(
                $student,
                2026,
                0,
                $input,
                "Fictional decision.",
            ),
            ConcurrentModificationException::class,
        );
    }

    public function testKnownCashCannotBeHiddenByLaterRemovalOrReleasedAsAnUnpaidReservation(): void
    {
        $f = $this->fixture();
        $student = $f->f->sap->sap->aid->student;
        $f->save();
        $paid = $f->eligibilityInput;
        $paid["pell_review"]["payment_review"]["current_paid_minor"] = 10000;
        $f->f->save($f->caseId, 1, $paid);
        $this->refuses(
            fn() => $f->save(1, ["kind" => "cancel", "qualified" => true]),
        );
        $f->f->save($f->caseId, 2, $f->eligibilityInput);
        $this->refuses(fn() => $f->save(1, $f->input(10000, 3)));
        $view = $f->service->show($student, 2026, version: 1);
        self::assertSame(369750, $view["summary"]["reserved_minor"]);
        self::assertFalse($view["sources_current"]);
    }

    public function testFinalAuditFailureAndSourceDateChangeRollBackTheWholeAwardReceiptAndHeader(): void
    {
        $f = $this->fixture();
        $s = $f->f->sap->sap->aid->g->sis;
        $student = $f->f->sap->sap->aid->student;
        $audit = new class ($s) implements AuditTrail {
            public bool $fail = true;
            public function __construct(private object $sis)
            {
            }
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                if ($action === "pell_award.recorded") {
                    if ($this->fail) {
                        throw new \RuntimeException(
                            "Fictional mandatory audit failure.",
                        );
                    }
                    $this->sis->clock->time = $this->sis->clock->time->modify(
                        "+1 day",
                    );
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $service = $f->make($audit);
        foreach ([true, false] as $fail) {
            $audit->fail = $fail;
            $s->clock->time = new \DateTimeImmutable("2026-12-21T12:00:00Z");
            $input = $f->input();
            $r = $service->review(
                $student,
                2026,
                0,
                $input,
                "Fictional decision.",
            );
            $before = [
                $s->sql->rows("sis_history_events"),
                $s->sql->rows("sis_history_operations"),
            ];
            $this->refuses(
                fn() => $service->confirm(
                    $student,
                    2026,
                    0,
                    $input,
                    "Fictional decision.",
                    new EntityId($r["operation_id"]),
                    $r["review_token"],
                ),
                $fail
                    ? \RuntimeException::class
                    : ConcurrentModificationException::class,
            );
            self::assertSame($before, [
                $s->sql->rows("sis_history_events"),
                $s->sql->rows("sis_history_operations"),
            ]);
            self::assertSame([], $s->sql->rows("sis_pell_awards"));
        }
    }

    public function testRoutingTamperingFailsClosedWithoutReplacingAnyOriginalFinancialFact(): void
    {
        $f = $this->fixture();
        $f->save();
        $s = $f->f->sap->sap->aid->g->sis;
        $student = $f->f->sap->sap->aid->student;
        $events = $s->sql->rows("sis_history_events");
        $s->sql->update(
            "sis_pell_awards",
            ["source_hash" => str_repeat("0", 64)],
            ["id" => PellAwardLedger::id($student, 2026)->value],
        );
        $this->refuses(
            fn() => $f->service->show($student, 2026),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
        self::assertSame($events, $s->sql->rows("sis_history_events"));
    }

    public function testAuthorizationHistoryIsPagedAndItsOldestOriginalVersionRemainsReadable(): void
    {
        $f = $this->fixture();
        $student = $f->f->sap->sap->aid->student;
        for ($version = 0; $version < 11; $version++) {
            $f->save($version, $f->input(10000 + $version));
        }
        $first = $f->service->show($student, 2026);
        self::assertCount(10, $first['history']);
        self::assertSame(2, $first['next_before']);
        $last = $f->service->show($student, 2026, before: $first['next_before']);
        self::assertCount(1, $last['history']);
        self::assertNull($last['next_before']);
        self::assertSame(10000, $f->service->show($student, 2026, version: 1)['summary']['reserved_minor']);
    }

    public function testSetupGuidanceDoesNotHideAnEarlierActualAuthorization(): void
    {
        $f = $this->fixture();
        $student = $f->f->sap->sap->aid->student;
        $f->save();
        $f->institution->settings['attended_routing_id'] = '00000001';
        $context = $f->service->context($student, 2026);
        self::assertFalse($context['institution_ready']);
        self::assertSame([], $context['items']);
        self::assertSame(369750, $context['summary']['reserved_minor']);
        self::assertFalse($context['sources_current']);
    }

    public function testAwardAuthorityDoesNotRequireOrGrantEligibilityCostAssignmentOrDisbursementDuties(): void
    {
        $f = $this->fixture();
        $s = $f->f->sap->sap->aid->g->sis;
        $duties = ['sis:aid:eligibility:decide', 'sis:aid:costs:assign', 'sis:aid:disburse', 'sis:finance:post'];
        foreach ($duties as $duty) {
            $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $f->f->sap->sap->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission['id']),
                false
            );
        }
        self::assertSame(1, $f->save()['version']);
    }

    public function testInstitutionalBusinessDateSurvivesUtcStorageAcrossMidnight(): void
    {
        $f = $this->fixture();
        $s = $f->f->sap->sap->aid->g->sis;
        $student = $f->f->sap->sap->aid->student;
        $s->clock->time = new \DateTimeImmutable('2026-12-21T23:30:00-08:00');
        $f->save();
        self::assertSame('2026-12-21', $f->service->show($student, 2026)['summary']['action_on']);
        $s->clock->time = $s->clock->time->setTimezone(new \DateTimeZone('UTC'));
        $view = $f->service->show($student, 2026);
        self::assertSame('2026-12-21', $view['summary']['action_on']);
        self::assertFalse($view['sources_current']);
    }
}
