<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellSettingsFixture;

final class PellSettingsTest extends TestCase
{
    private function fixture(): PellSettingsFixture
    {
        require_once dirname(__DIR__) . "/Support/PellSettingsFixture.php";
        return new PellSettingsFixture();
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
        self::fail("Unqualified institutional settings succeeded.");
    }

    public function testGuiSettingsStartDisabledAndEnableOnlyAfterAnActualReviewedPublication(): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $view = $service->show(2026);
        self::assertSame(0, $view["version"]);
        self::assertFalse($view["enabled"]);
        self::assertSame(["saig"], $view["providers"]);
        $this->refuses(fn() => $f->ledger->forYear(2026));
        $before = $f->sis->sql->rows("sis_history_events");
        $r = $service->review(
            2026,
            0,
            $f->input(),
            "Fictional institutional approval.",
        );
        self::assertSame($before, $f->sis->sql->rows("sis_history_events"));
        $saved = $service->confirm(
            2026,
            0,
            $f->input(),
            "Fictional institutional approval.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $actual = $f->ledger->forYear(2026);
        self::assertSame(
            $saved["event_id"],
            $actual["publication"]["event_id"],
        );
        self::assertSame(1, $actual["publication"]["version"]);
        self::assertSame("22222222", $actual["attended_routing_id"]);
        self::assertStringNotContainsString(
            "PARTICIPATION",
            json_encode($f->sis->sql->rows("sis_history_events")),
        );
        self::assertCount(1, $service->show(2026)["history"]);
    }

    public function testTargetYearSetupIsSeparateFromAuthorizationAndDoesNotCopyEarlierSettings(): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $f->save();
        $old = $service->show(2026);
        $view = $service->show(2027);
        self::assertSame([2027, 2026], $view['years']);
        self::assertSame(0, $view['version']);
        self::assertSame('', $view['settings']['attended_routing_id']);
        self::assertTrue($view['readiness']['setup_available']);
        self::assertTrue($view['readiness']['pell_indicators_available']);
        self::assertFalse($view['readiness']['authorizations_available']);
        self::assertFalse($view['readiness']['calculations_available']);
        self::assertFalse($view['readiness']['federal_exchange_available']);
        self::assertNull($view['readiness']['maximum_minor']);
        self::assertNull($view['readiness']['minimum_minor']);
        self::assertSame('1.0', $view['readiness']['isir_version']);
        $input = $f->input(false, 2027);
        $input['settings']['attended_routing_id'] = '33333333';
        $saved = $f->save(input: $input);
        $view = $service->show(2027);
        self::assertSame(1, $saved['version']);
        self::assertSame('33333333', $view['settings']['attended_routing_id']);
        self::assertFalse($view['enabled']);
        self::assertSame($old, $service->show(2026));
        $before = $f->sis->sql->rows('sis_history_events');
        $input['enabled'] = true;
        $this->refuses(fn() => $service->review(2027, 1, $input, 'Fictional premature enable request.'));
        $this->refuses(fn() => $f->ledger->forYear(2027));
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellScheduledAward::catalog(2027));
        self::assertSame($before, $f->sis->sql->rows('sis_history_events'));
    }

    public function testTargetYearReceiptSurvivesLaterYearDecisionsAndExpiryUnderCurrentAuthority(): void
    {
        $f = $this->fixture();
        $s = $f->service();
        $input = $f->input(false, 2027);
        $reason = 'Fictional target-year setup only.';
        $r = $s->review(2027, 0, $input, $reason);
        $confirm = fn() => $s->confirm(
            2027,
            0,
            $input,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $f->save();
        $later = $input;
        $later['settings']['participation_reference'] = 'FICTIONAL.LATER.2728.APPROVAL';
        $f->save(1, $later);
        $f->sis->clock->time = $f->sis->clock->time->modify('+2 days');
        $before = $f->sis->sql->rows('sis_history_events');
        self::assertSame($saved, $confirm());
        self::assertSame($before, $f->sis->sql->rows('sis_history_events'));
        self::assertFalse($s->show(2027, 1)['enabled']);
        self::assertEquals($input['settings'], $s->show(2027, 1)['settings']);
        $f->grant(false);
        $this->refuses($confirm, AccessDeniedException::class);
        $this->refuses(fn() => $s->show(2027), AccessDeniedException::class);
    }

    public function testTargetYearProofCannotPublishAnotherYearOrEnableAnUnreviewedYear(): void
    {
        $f = $this->fixture();
        $s = $f->service();
        $input = $f->input(false, 2027);
        $reason = 'Fictional year-specific setup.';
        $r = $s->review(2027, 0, $input, $reason);
        $before = $f->sis->sql->rows('sis_history_events');
        $this->refuses(
            fn() => $s->confirm(
                2026,
                0,
                $f->input(false),
                $reason,
                new EntityId($r['operation_id']),
                $r['review_token']
            ),
            \Domain\Shared\Exception\ValidationException::class
        );
        $enabled = $input;
        $enabled['enabled'] = true;
        $this->refuses(fn() => $s->confirm(
            2027,
            0,
            $enabled,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        ));
        self::assertSame($before, $f->sis->sql->rows('sis_history_events'));
        self::assertSame(0, $f->ledger->load(2027)['version']);
    }

    public function testUnknownYearUninstalledProvidersAndUnqualifiedOrInvalidIdentifiersAreRejected(): void
    {
        $f = $this->fixture();
        $changes = [];
        foreach (
            [
                "source_routing_id",
                "reporting_routing_id",
                "attended_routing_id",
                "enrollment_school_code",
            ] as $key
        ) {
            $input = $f->input();
            $input["settings"][$key] = "00000001";
            $changes[] = $input;
        }
        $input = $f->input();
        $input["settings"]["transport"] = "uninstalled";
        $changes[] = $input;
        $input = $f->input();
        $input["settings"]["year"] = 2027;
        $changes[] = $input;
        $input = $f->input();
        $input["qualified"] = false;
        $changes[] = $input;
        $input = $f->input();
        $input["enabled"] = "true";
        $changes[] = $input;
        $input = $f->input();
        $input["settings"]["participation_reference"] = "";
        $changes[] = $input;
        foreach ($changes as $input) {
            $this->refuses(
                fn() => $f
                    ->service()
                    ->review(
                        2026,
                        0,
                        $input,
                        "Fictional institutional approval.",
                    ),
            );
        }
        $this->refuses(fn() => $f->service()->show(2028));
        self::assertSame(0, $f->ledger->load(2026)["version"]);
        $f->providers->names[] = "fictional-provider";
        $input = $f->input();
        $input["settings"]["transport"] = "fictional-provider";
        self::assertSame(1, $f->save(input: $input)["version"]);
    }

    public function testDisableAndLaterChangesRetainTheOriginalPublicationAndRetryReceiptAfterExpiry(): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $r = $service->review(
            2026,
            0,
            $f->input(),
            "Fictional institutional approval.",
        );
        $confirm = fn() => $service->confirm(
            2026,
            0,
            $f->input(),
            "Fictional institutional approval.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $first = $confirm();
        $old = $f->ledger->forYear(2026);
        $f->save(1, $f->input(false));
        $this->refuses(fn() => $f->ledger->forYear(2026));
        $view = $service->show(2026, 1);
        self::assertTrue($view["enabled"]);
        self::assertSame(
            $old["participation_reference"],
            $view["settings"]["participation_reference"],
        );
        $f->sis->clock->time = $f->sis->clock->time->modify("+2 days");
        $events = $f->sis->sql->rows("sis_history_events");
        self::assertSame($first, $confirm());
        self::assertSame($events, $f->sis->sql->rows("sis_history_events"));
        $f->grant(false);
        $this->refuses($confirm, AccessDeniedException::class);
        $this->refuses(
            fn() => $service->show(2026),
            AccessDeniedException::class,
        );
    }

    public function testConcurrentChangesAndAProviderRemovedAfterReviewRequireFreshReview(): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $r = $service->review(
            2026,
            0,
            $f->input(),
            "Fictional institutional approval.",
        );
        $f->save();
        $this->refuses(
            fn() => $service->confirm(
                2026,
                0,
                $f->input(),
                "Fictional institutional approval.",
                new EntityId($r["operation_id"]),
                $r["review_token"],
            ),
            ConcurrentModificationException::class,
        );
        $r = $service->review(
            2026,
            1,
            $f->input(),
            "Fictional institutional approval.",
        );
        $f->providers->names = [];
        $this->refuses(
            fn() => $service->confirm(
                2026,
                1,
                $f->input(),
                "Fictional institutional approval.",
                new EntityId($r["operation_id"]),
                $r["review_token"],
            ),
        );
        self::assertSame(1, $f->ledger->load(2026)["version"]);
        self::assertSame(2, $f->save(1, $f->input(false))["version"]);
    }

    public function testMandatoryAuditFailureOrAuthorityRevocationRollsBackTheJournalAndOperationReceipt(): void
    {
        $f = $this->fixture();
        $audit = new class ($f) implements AuditTrail {
            public bool $fail = true;
            public function __construct(private PellSettingsFixture $fixture)
            {
            }
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                if ($action !== "pell_institution_settings.recorded") {
                    return;
                }
                if ($this->fail) {
                    throw new \RuntimeException(
                        "Fictional mandatory audit failure.",
                    );
                }
                $this->fixture->grant(false);
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        foreach ([true, false] as $fail) {
            $audit->fail = $fail;
            $service = $f->service($audit);
            $r = $service->review(
                2026,
                0,
                $f->input(),
                "Fictional institutional approval.",
            );
            $before = [
                $f->sis->sql->rows("sis_history_events"),
                $f->sis->sql->rows("sis_history_operations"),
            ];
            $this->refuses(
                fn() => $service->confirm(
                    2026,
                    0,
                    $f->input(),
                    "Fictional institutional approval.",
                    new EntityId($r["operation_id"]),
                    $r["review_token"],
                ),
                $fail ? \RuntimeException::class : AccessDeniedException::class,
            );
            self::assertSame($before, [
                $f->sis->sql->rows("sis_history_events"),
                $f->sis->sql->rows("sis_history_operations"),
            ]);
            self::assertSame(0, $f->ledger->load(2026)["version"]);
        }
    }

    public function testExistingAwardsRetainTheirActualSettingsAndBecomeStaleWhenAPublicationChanges(): void
    {
        require_once dirname(__DIR__) . "/Support/PellAwardFixture.php";
        require_once dirname(__DIR__) . "/Support/PellSettingsFixture.php";
        $pell = new \Tests\Support\PellAwardFixture();
        $s = $pell->f->sap->sap->aid->g->sis;
        $f = new PellSettingsFixture($s);
        $f->save();
        $pell->institution = $f->ledger;
        $pell->service = $pell->make();
        $pell->save();
        $student = $pell->f->sap->sap->aid->student;
        $before = $pell->service->show($student, 2026);
        self::assertTrue($before["sources_current"]);
        $original = $before["definition"];
        $f->save(1, $f->input(false));
        $view = $pell->service->show($student, 2026);
        self::assertFalse($view["sources_current"]);
        self::assertSame($original, $view["definition"]);
        $f->save(2);
        self::assertFalse(
            $pell->service->show($student, 2026)["sources_current"],
        );
        self::assertNotSame(
            $original["institution"]["publication"],
            $f->ledger->forYear(2026)["publication"],
        );
    }

    public function testSettingsHistoryIsBoundedAndPagedWithoutLosingTheFirstDecision(): void
    {
        $f = $this->fixture();
        for ($version = 0; $version < 11; $version++) {
            $f->save($version, $f->input($version % 2 === 0));
        }
        $first = $f->service()->show(2026);
        self::assertCount(10, $first["history"]);
        self::assertSame(2, $first["next_before"]);
        $last = $f->service()->show(2026, before: $first["next_before"]);
        self::assertCount(1, $last["history"]);
        self::assertNull($last["next_before"]);
        self::assertTrue($f->service()->show(2026, 1)["enabled"]);
    }
}
