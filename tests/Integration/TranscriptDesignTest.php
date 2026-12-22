<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptDesignLedger;
use Domain\Transcript\Service\TranscriptDesignService;
use Domain\Transcript\Service\TranscriptPresentation;
use Domain\Transcript\ValueObject\TranscriptDesign;
use Infrastructure\Documents\ProtectedTranscriptRenderer;
use Infrastructure\Documents\RegisteredTranscriptLayouts;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use Infrastructure\Persistence\Repository\SqlTranscriptDesignRepository;
use PHPUnit\Framework\TestCase;

final class TranscriptDesignTest extends TestCase
{
    private function fixture(?AuditTrail $audit = null, ?\SisFixture $sis = null): array
    {
        require_once dirname(__DIR__) . "/Support/TranscriptFixture.php";
        $t = new \TranscriptFixture($sis === null ? null : new \CampusFixture($sis));
        $s = $t->sis;
        $roles = new SqlAccessRepository($s->sql);
        $roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId(
                $s->sql->one("sis_access_permissions", [
                    "name" => TranscriptDesignService::MANAGE,
                ])["id"],
            ),
            true,
        );
        $ledger = new TranscriptDesignLedger(
            new SqlTranscriptDesignRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
        $catalog = new RegisteredTranscriptLayouts(designs: $ledger);
        $renderer = new ProtectedTranscriptRenderer($catalog);
        $service = new TranscriptDesignService(
            $ledger,
            $s->access,
            $roles,
            new SqlClassificationRepository($s->sql),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock),
            $renderer,
        );
        $d = array_replace(TranscriptDesign::defaults(), [
            "code" => "institution-arts",
            "label" => "Arts transcript",
        ]);
        return [$t, $service, $ledger, $catalog, $renderer, $d, $roles];
    }

    private function save(
        TranscriptDesignService $service,
        array $d,
        ?EntityId $id = null,
        int $v = 0,
    ): array {
        $r = $service->review($id, $v, $d, "Fictional reviewed publication.");
        return $service->confirm(
            new EntityId($r["proposal"]["id"]),
            $v,
            $d,
            $r["proposal"]["reason"],
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }

    public function testBusPublicationReadsBackWithoutRecording(): void
    {
        [$t, $service, , , , $d] = $this->fixture();
        $r = $service->review(null, 0, $d, "Fictional reviewed publication.");
        $args = [
            new EntityId($r["proposal"]["id"]),
            0,
            $d,
            $r["proposal"]["reason"],
            new EntityId($r["operation_id"]),
            $r["review_token"],
        ];
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $buses = new \ServiceBuses($service);
        $tables = ['sis_audit', 'sis_history_events'];
        $before = array_map($t->sis->sql->rows(...), $tables);
        try {
            $buses->queries()->execute(new \Domain\Transcript\Query\PublishedTranscriptLayoutQuery(...$args));
            self::fail('An unpublished layout must not read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        self::assertSame($before, array_map($t->sis->sql->rows(...), $tables));
        $buses->commands()->execute(new \Domain\Transcript\Command\PublishTranscriptLayoutCommand(...$args));
        $after = array_map($t->sis->sql->rows(...), $tables);
        $read = $buses->queries()->execute(new \Domain\Transcript\Query\PublishedTranscriptLayoutQuery(...$args));
        self::assertSame($service->confirm(...$args), $read);
        self::assertSame(1, $read['version']);
        self::assertSame($after, array_map($t->sis->sql->rows(...), $tables));
        $changed = $args;
        $changed[3] = 'Fictional different reason.';
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $service->confirmed(...$changed);
    }

    public function testPublicationRetryRetirementAndProtectedHistory(): void
    {
        [$t, $service, $ledger, $catalog, , $d] = $this->fixture();
        $r = $service->review(null, 0, $d, "Fictional reviewed publication.");
        self::assertStringContainsString("Alex Example", $r["preview_html"]);
        $id = new EntityId($r["proposal"]["id"]);
        $args = [
            $id,
            0,
            $d,
            $r["proposal"]["reason"],
            new EntityId($r["operation_id"]),
            $r["review_token"],
        ];
        $saved = $service->confirm(...$args);
        self::assertSame(1, $ledger->load($id)["version"]);
        self::assertCount(7, $catalog->available());
        $retained = $catalog->get($d["code"]);
        $d["active"] = false;
        $this->save($service, $d, $id, 1);
        $t->sis->clock->time = $t->sis->clock->now()->modify("+30 minutes");
        self::assertSame($saved, $service->confirm(...$args));
        $receipt = $service->receipt($id, new EntityId($r['operation_id']));
        self::assertSame($saved, array_intersect_key($receipt, $saved));
        self::assertTrue($receipt['definition']['active']);
        self::assertArrayNotHasKey('reason', $receipt);
        self::assertArrayNotHasKey('actor_id', $receipt);
        self::assertCount(6, $catalog->available());
        self::assertCount(2, $service->show($id)["history"]);
        self::assertSame(
            $retained->describe(),
            \Domain\Transcript\ValueObject\TranscriptLayout::fromArray(
                $retained->describe(),
            )->describe(),
        );
        $row = $t->sis->sql->rows("sis_history_events", [
            "event_id" => $saved["event_id"],
        ])[0];
        self::assertStringNotContainsString(
            "Arts transcript",
            json_encode($row, JSON_THROW_ON_ERROR),
        );
    }

    public function testDefaultsApplicabilityAndSourceConflicts(): void
    {
        [$t, $service, , $catalog, , $d] = $this->fixture();
        $d["default"] = true;
        $this->save($service, $d);
        self::assertSame(
            $d["code"],
            new TranscriptPresentation($catalog)->select([], true)->code,
        );
        $next = array_replace($d, ["code" => "institution-other"]);
        try {
            $this->save($service, $next);
            self::fail("Overlapping defaults accepted.");
        } catch (\InvalidArgumentException) {
            self::assertCount(7, $catalog->available());
        }
        $next["copies"] = "unofficial";
        $d["copies"] = "official";
        $id = new EntityId($service->page()["items"][0]["id"]);
        $this->save($service, $d, $id, 1);
        $this->save($service, $next);
        self::assertSame(
            "institution-other",
            new TranscriptPresentation($catalog)->select([], false)->code,
        );
        $this->expectException(
            \Domain\Shared\Exception\ValidationException::class,
        );
        new TranscriptPresentation($catalog)->select(
            [],
            true,
            "institution-other",
        );
    }

    public function testSavedLayoutRefusesReceiptDamageDuringAudit(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $s = $workflow->sis;
            $operation = null;
            $audit = $this->createStub(AuditTrail::class);
            $audit->method('record')->willReturnCallback(static function (
                EntityId $actor,
                string $action,
                EntityId $subject,
            ) use (
                $s,
                &$operation,
            ): void {
                $s->audit->record($actor, $action, $subject);
                if ($action === 'transcript_layout.receipt_read') {
                    $s->sql->update('sis_history_operations', ['sealed_receipt' => 'damaged fictional layout'], [
                        'id' => $operation->value,
                    ]);
                }
            });
            [, $service, , , , $definition] = $this->fixture($audit, $s);
            $review = $service->review(null, 0, $definition, 'Fictional reviewed layout.');
            $id = new EntityId($review['proposal']['id']);
            $operation = new EntityId($review['operation_id']);
            $accepted = $service->confirm(
                $id,
                0,
                $definition,
                $review['proposal']['reason'],
                $operation,
                $review['review_token'],
            );
            $before = $s->sql->rows('sis_audit');
            try {
                $service->receipt($id, $operation);
                self::fail('Returned a layout receipt after its evidence changed.');
            } catch (CorruptHistoryException) {
                self::assertSame($before, $s->sql->rows('sis_audit'));
            }
            [, $reader] = $this->fixture(sis: $s);
            self::assertSame($accepted['event_id'], $reader->receipt($id, $operation)['event_id']);
        } finally {
            $workflow->close();
        }
    }

    public function testOriginalPreparedBytesSurviveDesignRevisionAndOwnerUnofficialRemainsPrivate(): void
    {
        [$t, $service, , $catalog, $renderer, $d] = $this->fixture();
        $saved = $this->save($service, $d);
        $request = $t->request();
        $transcripts = $t->service($renderer, layouts: $catalog);
        $r = $transcripts->review($request, $d["code"]);
        $document = $transcripts->prepare(
            $request,
            new EntityId($r["operation_id"]),
            $r["revision"],
            true,
            $r["review_token"],
            $d["code"],
        );
        $id = new EntityId($document["id"]);
        $html = $transcripts->html($request, $id);
        $pdf = $transcripts->pdf($request, $id);
        self::assertStringStartsWith("%PDF-", $pdf);
        $d["heading"] = "Later institutional heading";
        $this->save($service, $d, new EntityId($saved["id"]), 1);
        self::assertSame($html, $transcripts->html($request, $id));
        self::assertSame($pdf, $transcripts->pdf($request, $id));
        self::assertFalse(
            $transcripts->view($request, $id)["academic_changed"],
        );
        $student = new EntityId(
            $t->repository->request($request)["student_id"],
        );
        $t->sis->access->staff = false;
        $t->sis->access->actor = $t->sis->admissions->person(
            $t->sis->admissions->student($student)->personId,
        )->ownerUserId;
        $events = $t->sis->sql->rows("sis_history_events");
        $copy = $transcripts->unofficial($student, staff: false, ceu: false, code: $d["code"]);
        self::assertStringContainsString("Unofficial copy", $copy);
        self::assertStringContainsString("Later institutional heading", $copy);
        self::assertSame($events, $t->sis->sql->rows("sis_history_events"));
        $t->sis->access->actor = EntityId::generate();
        $this->expectException(AccessDeniedException::class);
        $transcripts->unofficial($student, staff: false, ceu: false);
    }

    public function testExpiredAlteredAndRevokedReviewsCannotPublish(): void
    {
        [$t, $service, , , , $d, $roles] = $this->fixture();
        $r = $service->review(null, 0, $d, "Fictional reviewed publication.");
        $args = [
            new EntityId($r["proposal"]["id"]),
            0,
            $d,
            $r["proposal"]["reason"],
            new EntityId($r["operation_id"]),
            $r["review_token"],
        ];
        $args[2]["heading"] = "Substituted text";
        try {
            $service->confirm(...$args);
            self::fail("Changed input used an earlier review.");
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertSame([], $t->sis->sql->rows("sis_transcript_designs"));
        }
        $args[2] = $d;
        $roles->assign(
            GrantKind::UserPermission,
            $t->sis->access->actor,
            new EntityId(
                $t->sis->sql->one("sis_access_permissions", [
                    "name" => TranscriptDesignService::MANAGE,
                ])["id"],
            ),
            false,
        );
        $this->expectException(AccessDeniedException::class);
        $service->confirm(...$args);
    }

    public function testExpiredReviewAndConcurrentDefaultChangeLeaveNoPublication(): void
    {
        [$t, $service, , , , $d] = $this->fixture();
        $r = $service->review(null, 0, $d, "Fictional publication.");
        $args = [
            new EntityId($r["proposal"]["id"]),
            0,
            $d,
            $r["proposal"]["reason"],
            new EntityId($r["operation_id"]),
            $r["review_token"],
        ];
        $t->sis->clock->time = $t->sis->clock->now()->modify("+20 minutes");
        try {
            $service->confirm(...$args);
            self::fail("Expired publication accepted.");
        } catch (ConcurrentModificationException) {
            self::assertSame([], $t->sis->sql->rows("sis_transcript_designs"));
        }
        $r = $service->review(null, 0, $d, "Fictional publication.");
        $peer = array_replace($d, ["code" => "institution-peer"]);
        $this->save($service, $peer);
        $this->expectException(
            \Domain\Shared\Exception\ValidationException::class,
        );
        $service->confirm(
            new EntityId($r["proposal"]["id"]),
            0,
            $d,
            $r["proposal"]["reason"],
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }

    public function testLevelSpecificDefaultAndUnknownLevelFallback(): void
    {
        [$t, $service, , $catalog, , $d] = $this->fixture();
        $levels = new SqlClassificationRepository($t->sis->sql);
        $level = new \Domain\Catalog\ValueObject\ClassificationSnapshot(
            EntityId::generate(),
            "UG",
            "Undergraduate",
        );
        $levels->save(
            \Domain\Catalog\Enum\ClassificationKind::AcademicLevel,
            $level,
            true,
            true,
        );
        $d["default"] = true;
        $this->save($service, $d);
        $specific = array_replace($d, [
            "code" => "institution-undergrad",
            "levels" => [$level->describe()],
        ]);
        $saved = $this->save($service, $specific);
        $presentations = new TranscriptPresentation($catalog);
        self::assertSame(
            $specific["code"],
            $presentations->select(
                ["academic_level" => $level->describe()],
                true,
            )->code,
        );
        self::assertSame(
            $d["code"],
            $presentations->select(["academic_level" => null], true)->code,
        );
        self::assertCount(
            5,
            $presentations->choices(["academic_level" => null], true),
        );
        $r = $service->review(
            new EntityId($saved["id"]),
            1,
            $specific,
            "Fictional revision.",
        );
        $levels->save(
            \Domain\Catalog\Enum\ClassificationKind::AcademicLevel,
            new \Domain\Catalog\ValueObject\ClassificationSnapshot(
                $level->id,
                "UG",
                "Renamed undergraduate",
            ),
            true,
            false,
        );
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm(
            new EntityId($saved["id"]),
            1,
            $specific,
            "Fictional revision.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }

    public function testFinalAuditFailureRollsBackJournalAndHeader(): void
    {
        $audit = $this->createStub(AuditTrail::class);
        $audit
            ->method("record")
            ->willReturnCallback(static function (
                EntityId $actor,
                string $action,
            ): void {
                if ($action === "transcript_layout.published") {
                    throw new \RuntimeException("Fictional audit failure.");
                }
            });
        [$t, $service, , , , $d] = $this->fixture($audit);
        $before = $t->sis->sql->rows("sis_history_events");
        try {
            $this->save($service, $d);
            self::fail("Publication survived its failed audit.");
        } catch (\RuntimeException $e) {
            self::assertSame("Fictional audit failure.", $e->getMessage());
            self::assertSame($before, $t->sis->sql->rows("sis_history_events"));
            self::assertSame([], $t->sis->sql->rows("sis_transcript_designs"));
        }
    }

    public function testTamperedHeaderFailsClosedAndCeuCopyContainsNoAcademicCredits(): void
    {
        [$t, $service, $ledger, $catalog, $renderer, $d] = $this->fixture();
        $d["purpose"] = "continuing_education";
        $saved = $this->save($service, $d);
        $sample = \Domain\Transcript\Service\TranscriptDesignPreview::document(
            $d,
        );
        $sample["copy"] = "unofficial";
        $html = $renderer->html($sample);
        self::assertStringContainsString("Total earned CEUs", $html);
        self::assertStringNotContainsString('Current term label at preparation', $html);
        $sample['credits'][0]['term_label_retained'] = false;
        self::assertStringContainsString('Current term label at preparation', $renderer->html($sample));
        $sample['credits'][0]['term_label_retained'] = true;
        self::assertStringNotContainsString('Current term label at preparation', $renderer->html($sample));
        self::assertStringNotContainsString("Cumulative GPA", $html);
        self::assertStringNotContainsString("Total earned credits", $html);
        $t->sis->sql->update(
            "sis_transcript_designs",
            ["source_hash" => str_repeat("0", 64)],
            ["id" => $saved["id"]],
        );
        $this->expectException(
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
        $catalog->get($d["code"]);
    }

    public function testOfficialPreparationStillOffersCeuAndAcademicLayouts(): void
    {
        [$t, , , $catalog, $renderer] = $this->fixture();
        $request = $t->request();
        $service = $t->service($renderer, layouts: $catalog);
        $review = $service->review($request);
        $codes = array_column($review['layouts'], 'code');
        self::assertContains('ceu-letter', $codes);
        self::assertContains('classic-letter', $codes);
        $ceu = $service->review($request, 'ceu-letter');
        self::assertSame('continuing_education', $ceu['snapshot']['purpose']);
        self::assertArrayNotHasKey('gpa_milli', $ceu['snapshot']['totals']);
    }

    public function testNewDocumentsUsePublishedLevelAfterWorkingProgramLevelChanges(): void
    {
        [$t, $service, , $catalog, $renderer, $d] = $this->fixture();
        require_once dirname(__DIR__) . '/Support/ProgramPublicationFixture.php';
        $s = $t->sis;
        $publisher = new \ProgramPublicationFixture($s);
        $year = $publisher->calendar->year(2024);
        $levels = new SqlClassificationRepository($s->sql);
        $level = new \Domain\Catalog\ValueObject\ClassificationSnapshot(EntityId::generate(), 'UG', 'Undergraduate');
        $levels->save(\Domain\Catalog\Enum\ClassificationKind::AcademicLevel, $level, true, true);
        $draft = $publisher->service->draft($s->program);
        $publisher->service->save(
            $s->program,
            'ARTS-UG',
            'Arts undergraduate',
            'Fictional description',
            null,
            $level->id,
            null,
            $draft['revision']
        );
        $r = $publisher->service->review($s->program, new EntityId($year['id']), 'Fictional original program.');
        $publisher->service->publish($s->program, $r['review_token']);
        $person = $s->legacyPerson($s->user(), 'Alex', 'Example');
        $app = $s->legacyApplication($person->id, $s->program, new EntityId($year['terms'][0]['id']));
        $s->legacyAdmissionDecision($app->id, true);
        $student = $s->matriculate($app->id);
        $request = EntityId::generate();
        $actor = $s->access->actor;
        $s->access->actor = $person->ownerUserId;
        $t->campus->service->requestTranscript($request, $student->id, 'pickup', '');
        $s->access->actor = $actor;
        $d['levels'] = [$level->describe()];
        $d['default'] = true;
        $this->save($service, $d);
        $s->sql->update('sis_program_details', ['academic_level_id' => null], ['id' => $s->program->value]);
        $view = $t->service($renderer, layouts: $catalog)->review($request);
        self::assertSame($d['code'], $view['layout']['code']);
        self::assertSame($level->describe(), $view['layout_scope']['academic_level']);
        self::assertArrayNotHasKey('academic_level', $view['snapshot']);
    }

    public function testRetirementKeepsOriginalLevelsAfterClassificationChanges(): void
    {
        [$t, $service, , $catalog, , $d] = $this->fixture();
        $levels = new SqlClassificationRepository($t->sis->sql);
        $level = new \Domain\Catalog\ValueObject\ClassificationSnapshot(EntityId::generate(), 'UG', 'Undergraduate');
        $levels->save(\Domain\Catalog\Enum\ClassificationKind::AcademicLevel, $level, true, true);
        $d['levels'] = [$level->describe()];
        $saved = $this->save($service, $d);
        $levels->save(
            \Domain\Catalog\Enum\ClassificationKind::AcademicLevel,
            new \Domain\Catalog\ValueObject\ClassificationSnapshot($level->id, 'UG', 'Earlier classification'),
            false,
            false
        );
        $d['active'] = false;
        $this->save($service, $d, new EntityId($saved['id']), 1);
        self::assertEquals($level->describe(), $service->show(new EntityId($saved['id']))['definition']['levels'][0]);
        self::assertCount(6, $catalog->available());
    }

    public function testSourceChangedDuringFinalAuditRollsBackPublication(): void
    {
        $sis = null;
        $levelId = EntityId::generate();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action
        ) use (
            &$sis,
            $levelId
): void {
            if ($action === 'transcript_layout.published') {
                $sis->sql->update(
                    'sis_catalog_classifications',
                    ['title' => 'Changed during final audit'],
                    ['id' => $levelId->value]
                );
            }
        });
        [$t, $service, , , , $d] = $this->fixture($audit);
        $sis = $t->sis;
        $level = new \Domain\Catalog\ValueObject\ClassificationSnapshot($levelId, 'UG', 'Undergraduate');
        (new SqlClassificationRepository($sis->sql))->save(
            \Domain\Catalog\Enum\ClassificationKind::AcademicLevel,
            $level,
            true,
            true
        );
        $d['levels'] = [$level->describe()];
        $before = $sis->sql->rows('sis_history_events');
        try {
            $this->save($service, $d);
            self::fail('A changed source survived the final acceptance fence.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $sis->sql->rows('sis_history_events'));
            self::assertSame([], $sis->sql->rows('sis_transcript_designs'));
            $row = $sis->sql->one('sis_catalog_classifications', ['id' => $levelId->value]);
            self::assertSame('Undergraduate', $row['title']);
        }
    }

    public function testReorderedSectionsKeepCredentialsStandingAndAcademicFacts(): void
    {
        [, , , , $renderer, $d] = $this->fixture();
        $d['sections'] = array_reverse($d['sections']);
        $sample = \Domain\Transcript\Service\TranscriptDesignPreview::document($d);
        $sample['standing'] = ['through' => '2026-11-29', 'periods' => [
            ['code' => 'GOOD', 'title' => 'Good standing', 'starts_on' => '2026-01-01', 'ends_on' => null]]];
        $sample['credentials'] = [['proposal' => ['title' => 'Bachelor of Arts', 'awarded_on' => '2026-11-20',
            'honors' => 'With distinction'], 'term' => ['code' => 'FALL'], 'program' => ['title' => 'Arts'],
            'components' => [['code' => 'HIST', 'title' => 'History major']]]];
        $html = $renderer->html($sample);
        foreach (
            ['Bachelor of Arts', 'With distinction', 'History major', 'Good standing', 'HIST 101',
            'Alex Example', 'Cumulative GPA', 'SAMPLE-0001'] as $text
        ) {
            self::assertStringContainsString($text, $html);
        }
        self::assertLessThan(strpos($html, 'Academic credit history;'), strpos($html, 'Total attempted credits'));
    }

    public function testHostileDefinitionsFailAndPlainTextCannotExecute(): void
    {
        [$t, $service, , , , $d] = $this->fixture();
        $invalid = [
            array_replace($d, ["sections" => ["identity"]]),
            array_replace($d, ["code" => "../template.php"]),
            array_replace($d, ["logo" => "<svg/>"]),
            array_replace($d, [
                "style" => array_replace($d["style"], ["accent" => "#ffffff"]),
            ]),
        ];
        foreach ($invalid as $v) {
            try {
                $service->review(null, 0, $v, "Fictional publication.");
                self::fail("Unsafe definition accepted.");
            } catch (\InvalidArgumentException) {
                self::assertSame(
                    [],
                    $t->sis->sql->rows("sis_transcript_designs"),
                );
            }
        }
        $d["heading"] = '<script>alert("fictional")</script>';
        $r = $service->review(null, 0, $d, "Fictional publication.");
        self::assertStringNotContainsString("<script>", $r["preview_html"]);
        self::assertStringContainsString("&lt;script&gt;", $r["preview_html"]);
    }
}
