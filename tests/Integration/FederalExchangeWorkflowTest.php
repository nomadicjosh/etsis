<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\RecordNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FederalExchangeFixture;

final class FederalExchangeWorkflowTest extends TestCase
{
    private array $fixtures = [];

    private function fixture(): FederalExchangeFixture
    {
        require_once dirname(__DIR__) . "/Support/FederalExchangeFixture.php";
        $f = new FederalExchangeFixture();
        $this->fixtures[] = $f;
        return $f;
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->close();
        }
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
        self::fail("An invalid federal operation succeeded.");
    }

    public function testPrepareAtomicallyRetainsExactSourcesLinksAndFinancialFenceWithoutPostingMoney(): void
    {
        $f = $this->fixture();
        $s = $f->f->sis;
        $student = new EntityId($f->f->award["student_id"]);
        $money = $s->sql->rows("sis_journals");
        $before = $s->sql->rows("sis_history_events");
        $r = $f->reviewPrepare();
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        self::assertSame([], $s->sql->rows("sis_federal_exchanges"));
        self::assertStringNotContainsString("000001234", json_encode($r));
        self::assertStringNotContainsString("2005-03-19", json_encode($r));
        self::assertStringNotContainsString("wire", json_encode($r));
        $saved = $f->prepare($r);
        $file = new EntityId($saved["id"]);
        self::assertSame(1, $saved["version"]);
        self::assertSame("prepared", $f->service->show($file)["status"]);
        $view = $f->f->pell->service->show($student, 2026);
        self::assertTrue($view["federal_blocked"]);
        self::assertTrue($view["sources_current"]);
        self::assertSame(2, $view["version"]);
        self::assertSame(369750, $view["summary"]["reserved_minor"]);
        $this->refuses(
            fn() => $f->f->pell->save(2, [
                "kind" => "cancel",
                "qualified" => true,
            ]),
        );
        $this->refuses(fn() => $f->f->pell->save(2, $f->f->pell->input(10000)));
        self::assertCount(1, $f->service->forAward($student, 2026)["items"]);
        self::assertSame($money, $s->sql->rows("sis_journals"));
        self::assertStringNotContainsString(
            "000001234",
            json_encode($s->sql->rows("sis_history_events")),
        );
    }

    public function testHandoffAuthorizesOnlyAFreshPrivateCopyAndTransferDoesNotClaimAgencyAcceptance(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()["id"]);
        $this->refuses(
            fn() => $f->service->download($file),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $f->action($file, 1, ["kind" => "handoff", "qualified" => true]);
        $actual = $f->service->download($file);
        self::assertSame($f->files->read($file)->bytes(), $actual->bytes());
        self::assertStringContainsString(
            "<SSN>000001234</SSN>",
            $actual->bytes(),
        );
        $f->action($file, 2, [
            "kind" => "transfer",
            "occurred_on" => "2026-12-21",
            "reference" => "FICTIONAL.SAIG.TRANSFER",
            "qualified" => true,
        ]);
        self::assertSame("transferred", $f->service->show($file)["status"]);
        $this->refuses(
            fn() => $f->service->download($file),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $this->refuses(fn() => $f->action($file, 3, $f->release()));
    }
    public function testRetainedHandoffRemainsSourceBoundAcrossDaysWithoutOpeningFreshOrigination(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()['id']);
        $f->f->sis->clock->time = $f->f->sis->clock->time->modify('+1 day');
        $f->action($file, 1, ['kind' => 'handoff', 'qualified' => true]);
        self::assertSame($f->files->read($file)->bytes(), $f->service->download($file)->bytes());
        $this->refuses(
            fn() => $f->f->build(),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
    }

    public function testReceiptAcceptanceAndCorrectionRemainSeparateAndExposeNoRawIdentities(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()["id"]);
        $f->action($file, 1, ["kind" => "handoff", "qualified" => true]);
        $version = 2;
        foreach (
            [
                "received" => "received",
                "matched" => "accepted",
                "corrected" => "review_required",
            ] as $kind => $expected
        ) {
            $r = $f->service->reviewResponse(
                $file,
                $version,
                $f->response($file, $kind),
                $f->responseFacts(),
                "Fictional verified federal response.",
            );
            $safe = json_encode($r, JSON_THROW_ON_ERROR);
            foreach (
                [
                    "000001234",
                    "2005-03-19",
                    "<CommonRecord",
                    "wire",
                    "Applicant",
                ] as $private
            ) {
                self::assertStringNotContainsString($private, $safe);
            }
            $saved = $f->service->confirm(
                $file,
                $version,
                $r["input"],
                "Fictional verified federal response.",
                new EntityId($r["operation_id"]),
                $r["review_token"],
            );
            self::assertSame(++$version, $saved["version"]);
            self::assertSame($expected, $f->service->show($file)["status"]);
        }
        self::assertTrue(
            $f->f->pell->service->show(
                new EntityId($f->f->award["student_id"]),
                2026,
            )["federal_blocked"],
        );
        $view = json_encode($f->service->show($file), JSON_THROW_ON_ERROR);
        foreach (
            ["000001234", "2005-03-19", "<CommonRecord", "wire", "Applicant"] as $private
        ) {
            self::assertStringNotContainsString($private, $view);
        }
        $this->refuses(fn() => $f->action($file, $version, $f->release()));
    }

    public function testControlledReleasePermitsAnAmendmentAndLateResponseReactivatesTheOriginalFence(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()["id"]);
        $f->action($file, 1, ["kind" => "handoff", "qualified" => true]);
        $f->action($file, 2, $f->release());
        self::assertSame("released", $f->service->show($file)["status"]);
        $f->f->pell->save(2, $f->f->pell->input(10000));
        $r = $f->service->reviewResponse(
            $file,
            3,
            $f->response($file),
            $f->responseFacts(),
            "Fictional late COD response.",
        );
        $f->service->confirm(
            $file,
            3,
            $r["input"],
            "Fictional late COD response.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        self::assertSame("review_required", $f->service->show($file)["status"]);
        $view = $f->f->pell->service->show(
            new EntityId($f->f->award["student_id"]),
            2026,
        );
        self::assertTrue($view["federal_blocked"]);
        self::assertSame(10000, $view["summary"]["reserved_minor"]);
        $this->refuses(
            fn() => $f->f->pell->save(3, [
                "kind" => "cancel",
                "qualified" => true,
            ]),
        );
    }

    public function testDeletedRoutingCannotHideTheProtectedParentLinkOrAllowAnAwardChange(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()["id"]);
        $s = $f->f->sis;
        $events = $s->sql->rows("sis_history_events");
        $s->sql->execute("DELETE FROM sis_federal_exchanges WHERE id = ?", [
            $file->value,
        ]);
        $this->refuses(
            fn() => $f->f->pell->save(2, [
                "kind" => "cancel",
                "qualified" => true,
            ]),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
        self::assertSame($events, $s->sql->rows("sis_history_events"));
    }

    public function testOriginalPrepareAndHandoffReceiptsSurviveReleaseSourceVoidExpiryAndArtifactLoss(): void
    {
        $f = $this->fixture();
        $review = $f->reviewPrepare();
        $saved = $f->prepare($review);
        $file = new EntityId($saved["id"]);
        $input = ["kind" => "handoff", "qualified" => true];
        $r = $f->service->review($file, 1, $input, "Fictional actual handoff.");
        $confirm = fn() => $f->service->confirm(
            $file,
            1,
            $input,
            "Fictional actual handoff.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        $handoff = $confirm();
        $f->action($file, 2, $f->release());
        $f->f->pell->f->save($f->f->pell->caseId, 1, [
            "kind" => "void",
            "owner_message" => "Fictional new review required.",
        ]);
        $f->f->sis->clock->time = $f->f->sis->clock->time->modify("+2 days");
        unlink($f->directory . "/" . $file->value . "/file.protected");
        $before = $f->f->sis->sql->rows("sis_history_events");
        self::assertSame($saved, $f->prepare($review));
        self::assertSame($handoff, $confirm());
        self::assertSame($before, $f->f->sis->sql->rows("sis_history_events"));
        $f->f->grant("sis:aid:exchange:submit", false);
        $this->refuses(
            fn() => $f->prepare($review),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $this->refuses(
            $confirm,
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
    }

    public function testIndependentResolveAndSensitiveReadDutiesAndFreshDownloadLeaseAreRequired(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()["id"]);
        $f->f->grant("sis:aid:exchange:resolve", false);
        $this->refuses(
            fn() => $f->action($file, 1, $f->release()),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $f->f->grant("sis:aid:exchange:resolve", true);
        $f->f->grant("sis:person:ssn:read", false);
        self::assertSame("prepared", $f->service->show($file)["status"]);
        $this->refuses(
            fn() => $f->action($file, 1, [
                "kind" => "handoff",
                "qualified" => true,
            ]),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $f->f->grant("sis:person:ssn:read", true);
        $f->action($file, 1, ["kind" => "handoff", "qualified" => true]);
        $f->f->sis->clock->time = $f->f->sis->clock->time->modify("+6 minutes");
        $this->refuses(
            fn() => $f->service->download($file),
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $f->action($file, 2, ["kind" => "handoff", "qualified" => true]);
        self::assertNotNull($f->service->download($file));
    }

    public function testFinalAuditFailureRollsBackBothProtectedRootsHeadersAndOperationReceipts(): void
    {
        $f = $this->fixture();
        $audit = new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                if ($action === "federal_exchange.prepared") {
                    throw new \RuntimeException(
                        "Fictional mandatory audit failure.",
                    );
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f->service = $f->make($audit);
        $r = $f->reviewPrepare();
        $s = $f->f->sis;
        $before = array_map($s->sql->rows(...), [
            "sis_history_events",
            "sis_history_streams",
            "sis_history_operations",
            "sis_pell_awards",
            "sis_federal_exchanges",
        ]);
        $this->refuses(fn() => $f->prepare($r), \RuntimeException::class);
        self::assertSame(
            $before,
            array_map($s->sql->rows(...), [
                "sis_history_events",
                "sis_history_streams",
                "sis_history_operations",
                "sis_pell_awards",
                "sis_federal_exchanges",
            ]),
        );
        self::assertSame(
            1,
            $f->f->pell->ledger->load(new EntityId($f->f->award["id"]))[
                "version"
            ],
        );
        self::assertNotNull($f->files->read(new EntityId($r["file_id"])));
    }

    public function testChangedProtectedIdentityInvalidatesAnUnacceptedFileReviewWithoutChangingEitherRoot(): void
    {
        $f = $this->fixture();
        $r = $f->reviewPrepare();
        $f->f->identity("000005678", 1);
        $s = $f->f->sis;
        $before = array_map($s->sql->rows(...), [
            "sis_history_events",
            "sis_history_operations",
            "sis_pell_awards",
        ]);
        $this->refuses(
            fn() => $f->prepare($r),
            \Domain\Shared\Exception\ValidationException::class,
        );
        self::assertSame(
            $before,
            array_map($s->sql->rows(...), [
                "sis_history_events",
                "sis_history_operations",
                "sis_pell_awards",
            ]),
        );
        self::assertSame([], $s->sql->rows("sis_federal_exchanges"));
    }

    public function testUnmatchedAndDuplicateResponseBytesAreRejectedBeforeRetainingAnotherArtifact(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()["id"]);
        $f->action($file, 1, ["kind" => "handoff", "qualified" => true]);
        $xml = $f->response($file);
        $id = $f->files->read($file)->externalId;
        $wrong = str_replace($id, "2026-12-21T12:00:01.0011111111", $xml);
        $this->refuses(
            fn() => $f->service->reviewResponse(
                $file,
                2,
                $wrong,
                $f->responseFacts(),
                "Fictional unmatched response.",
            ),
        );
        self::assertCount(1, glob($f->directory . "/*"));
        $r = $f->service->reviewResponse(
            $file,
            2,
            $xml,
            $f->responseFacts(),
            "Fictional matched response.",
        );
        $f->service->confirm(
            $file,
            2,
            $r["input"],
            "Fictional matched response.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        self::assertCount(2, glob($f->directory . "/*"));
        $this->refuses(
            fn() => $f->service->reviewResponse(
                $file,
                3,
                $xml,
                $f->responseFacts(),
                "Fictional duplicate response.",
            ),
        );
        self::assertCount(2, glob($f->directory . "/*"));
        self::assertSame(3, $f->f->ledger->load($file)["version"]);
    }
    public function testFinalAuthorityOrSourceDateChangesRollBackBothRootsAndKeepOriginalAuthorization(): void
    {
        foreach (['authority', 'date'] as $mode) {
            $f = $this->fixture();
            $audit = new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private FederalExchangeFixture $fixture, private string $mode)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'federal_exchange.prepared') {
                        return;
                    }
                    if ($this->mode === 'authority') {
                        $this->fixture->f->grant('sis:aid:exchange:submit', false);
                    } else {
                        $clock = $this->fixture->f->sis->clock;
                        $clock->time = $clock->time->modify('+1 day');
                    }
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
            };
            $f->service = $f->make($audit);
            $r = $f->reviewPrepare();
            $s = $f->f->sis;
            $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
                'sis_pell_awards', 'sis_federal_exchanges', 'sis_access_user_permissions'];
            $before = array_map($s->sql->rows(...), $tables);
            $this->refuses(fn() => $f->prepare($r), $mode === 'authority'
                ? \Domain\Shared\Exception\AccessDeniedException::class
                : \Domain\Shared\Exception\ConcurrentModificationException::class);
            self::assertSame($before, array_map($s->sql->rows(...), $tables));
        }
    }

    public function testOwnerHistoryContainsFinancialDecisionsWithoutPrivateFederalLinkDetails(): void
    {
        $f = $this->fixture();
        $f->prepare();
        $s = $f->f->sis;
        $s->access->actor = $f->f->pell->f->sap->sap->aid->owner;
        $view = $f->f->pell->service->show(new EntityId($f->f->award['student_id']), 2026, 'owner');
        self::assertCount(1, $view['history']);
        self::assertSame(369750, $view['summary']['reserved_minor']);
        $json = json_encode($view, JSON_THROW_ON_ERROR);
        $privateKeys = ['exchange_ids', 'federal_blocked', 'wire', '000001234', '2005-03-19',
            'link_exchange', '11111111'];
        foreach ($privateKeys as $private) {
            self::assertStringNotContainsString($private, $json);
        }
        $f->f->grant('sis:aid:exchange:read', false);
        $this->refuses(
            fn() => $f->service->forAward(new EntityId($f->f->award['student_id']), 2026),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }

    public function testStatusAndHistoryHidePredictableWireDigestsFromStaffWithoutSsnAuthority(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()['id']);
        $f->action($file, 1, ['kind' => 'handoff', 'qualified' => true]);
        $r = $f->service->reviewResponse(
            $file,
            2,
            $f->response($file),
            $f->responseFacts(),
            'Fictional actual response.'
        );
        $f->service->confirm(
            $file,
            2,
            $r['input'],
            'Fictional actual response.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $outboundHash = $f->files->read($file)->metadata()['sha256'];
        $inboundHash = $f->files->read(new EntityId($r['input']['file_id']))->metadata()['sha256'];
        $f->f->grant('sis:person:ssn:read', false);
        $json = json_encode([$f->service->show($file),
            $f->service->forAward(new EntityId($f->f->award['student_id']), 2026)], JSON_THROW_ON_ERROR);
        foreach ([$outboundHash, $inboundHash, 'sha256', 'ssn_last_four'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
    }
    public function testExchangeOperatorsCanProcessAnApprovedAwardWithoutReceivingAwardMutationAuthority(): void
    {
        $f = $this->fixture();
        $f->f->grant('sis:aid:award', false);
        $file = new EntityId($f->prepare()['id']);
        $f->action($file, 1, ['kind' => 'handoff', 'qualified' => true]);
        self::assertNotNull($f->service->download($file));
        $r = $f->service->reviewResponse(
            $file,
            2,
            $f->response($file),
            $f->responseFacts(),
            'Fictional actual response.'
        );
        $f->service->confirm(
            $file,
            2,
            $r['input'],
            'Fictional actual response.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        self::assertSame('accepted', $f->service->show($file)['status']);
        $this->refuses(
            fn() => $f->f->pell->save(2, $f->f->pell->input(10000)),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }

    public function testFinancialInventoryChangedDuringRequiredReadAuditIsRejectedAndRolledBack(): void
    {
        $f = $this->fixture();
        require_once dirname(__DIR__) . '/Support/PellPostingFixture.php';
        $posting = new \Tests\Support\PellPostingFixture($f->f->pell);
        $posting->save(5000);
        $s = $f->f->sis;
        $events = $s->sql->rows('sis_history_events');
        $journals = $s->sql->rows('sis_journals');
        $f->service = $f->make(new class ($posting) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private \Tests\Support\PellPostingFixture $posting)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'federal_exchange.award_read') {
                    $this->posting->save(1000);
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        });
        try {
            $f->service->forAward($posting->student, 2026);
            self::fail('Changed financial inventory was returned as an unchanged audited read.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($events, $s->sql->rows('sis_history_events'));
            self::assertSame($journals, $s->sql->rows('sis_journals'));
        }
    }

    public function testConfirmedPreparationAndActionReadBackWithoutRecording(): void
    {
        $f = $this->fixture();
        $sql = $f->f->sis->sql;
        $review = $f->reviewPrepare();
        $args = [new EntityId($f->f->award["student_id"]), 2026, 1, $f->f->facts(),
            "Fictional actual file preparation.", new EntityId($review["file_id"]), $review["document_id"],
            new EntityId($review["operation_id"]), $review["review_token"]];
        $rows = fn(): array => [$sql->rows("sis_audit"), $sql->rows("sis_history_events")];
        $before = $rows();
        try {
            $f->service->prepared(...$args);
            self::fail("An unprepared file read back.");
        } catch (RecordNotFoundException) {
        }
        self::assertSame($before, $rows());
        $saved = $f->prepare($review);
        $after = $rows();
        self::assertSame($saved, $f->service->prepared(...$args));
        self::assertSame($after, $rows());
        $file = new EntityId($saved["id"]);
        $input = ["kind" => "handoff", "qualified" => true];
        $r = $f->service->review($file, 1, $input, "Fictional actual handoff.");
        $action = [$file, 1, $input, "Fictional actual handoff.", new EntityId($r["operation_id"]), $r["review_token"]];
        $before = $rows();
        try {
            $f->service->confirmed(...$action);
            self::fail("An unconfirmed action read back.");
        } catch (RecordNotFoundException) {
        }
        self::assertSame($before, $rows());
        $handoff = $f->service->confirm(...$action);
        $after = $rows();
        self::assertSame($handoff, $f->service->confirmed(...$action));
        self::assertSame($after, $rows());
    }

    public function testStagedResponseIsRetainedUnderTheCallerIdAndReviewedSeparately(): void
    {
        $f = $this->fixture();
        $file = new EntityId($f->prepare()["id"]);
        $f->action($file, 1, ["kind" => "handoff", "qualified" => true]);
        $response = EntityId::generate();
        $f->service->stageResponse($file, 2, $f->response($file), $f->responseFacts(), false, $response);
        $r = $f->service->stagedResponse($file, 2, $f->responseFacts(), "Fictional COD response.", false, $response);
        self::assertSame($response->value, $r["input"]["file_id"]);
        self::assertSame("response", $r["input"]["kind"]);
        $f->service->confirm(
            $file,
            2,
            $r["input"],
            "Fictional COD response.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        self::assertNotSame("handed_off", $f->service->show($file)["status"]);
    }

    public function testStagedRequestFileIsStoredUnderTheCallerIdAndReviewedSeparately(): void
    {
        $f = $this->fixture();
        $sql = $f->f->sis->sql;
        $student = new EntityId($f->f->award["student_id"]);
        $reason = "Fictional actual file preparation.";
        $file = EntityId::generate();
        $before = $sql->rows("sis_audit");
        try {
            $f->service->stagedPrepare($student, 2026, 1, $f->f->facts(), $reason, $file);
            self::fail("An unstaged request file was reviewed.");
        } catch (RecordNotFoundException) {
        }
        self::assertSame($before, $sql->rows("sis_audit"));
        $actions = fn(): array => array_count_values(array_column($sql->rows("sis_audit"), "action"));
        $start = $actions();
        $f->reviewPrepare();
        $direct = $actions();
        $f->service->stagePrepare($student, 2026, 1, $f->f->facts(), $reason, $file);
        $review = $f->service->stagedPrepare($student, 2026, 1, $f->f->facts(), $reason, $file);
        self::assertSame($file->value, $review["file_id"]);
        $staged = $actions();
        foreach ($staged as $action => $n) {
            self::assertSame(($direct[$action] ?? 0) - ($start[$action] ?? 0), $n - ($direct[$action] ?? 0), $action);
        }
        $saved = $f->prepare($review);
        self::assertSame($file->value, $saved["id"]);
    }
}
