<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\ProcessorStatementFixture;

final class ProcessorStatementTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) .
        "/Support/ProcessorStatementFixture.php";
    }

    public function testTwoPassServerImportPagesAndNotifiesWithoutPostingMoney(): void
    {
        $f = new ProcessorStatementFixture(101);
        $s = $f->f->g->sis;
        $before = count($s->sql->rows("sis_history_events"));
        $r = $f->start();
        self::assertSame(0, $f->calls);
        self::assertSame("queued", $r["job"]["state"]);
        self::assertSame("processed", $f->worker->runOne());
        $mid = $f->service->show(new EntityId($r["id"]));
        self::assertSame(50, $mid["row_count"]);
        self::assertSame([], $mid["items"]);
        $f->complete();
        self::assertSame(6, $f->calls);
        $p = $f->service->show(new EntityId($r["id"]));
        self::assertSame("complete", $p["phase"]);
        self::assertSame(101, $p["checked"]);
        self::assertCount(20, $p["items"]);
        self::assertSame(20, $p["next_offset"]);
        self::assertSame("unmatched", $p["items"][0]["match"]["state"]);
        self::assertSame(12000 * 101, $p["net_minor"]);
        self::assertCount(
            1,
            $f->service->show(new EntityId($r["id"]), 100)["items"],
        );
        self::assertSame($before, count($s->sql->rows("sis_history_events")));
        self::assertNull($f->queue->artifact(new EntityId($r["job"]["id"])));
        self::assertCount(1, $f->queue->notices($s->access->actor, false));
        $row = $s->sql->one("sis_processor_statements", ["id" => $r["id"]]);
        self::assertStringNotContainsString(
            "txn_fictional",
            $row["encrypted_payload"],
        );
    }

    public function testFreshSourceMatchesChangeAfterAReviewedOffsetAndWorkingDeletionPreservesEvents(): void
    {
        $f = new ProcessorStatementFixture();
        $r = $f->start();
        $f->complete();
        $review = $f->f->review();
        $saved = $f->f->service->confirm($review["review_token"]);
        $id = new EntityId($r["id"]);
        $p = $f->service->show($id);
        self::assertSame("matched", $p["items"][0]["match"]["state"]);
        self::assertSame($saved["id"], $p["items"][0]["match"]["id"]);
        $offset = $f->f->service->reviewCorrection(
            new EntityId($saved["id"]),
            1,
            "2026-08-10",
            "Correct fictional source.",
        );
        $f->f->service->confirm($offset["review_token"]);
        self::assertSame(
            "offset",
            $f->service->show($id)["items"][0]["match"]["state"],
        );
        $s = $f->f->g->sis;
        $before = $s->sql->rows("sis_history_events");
        $f->service->remove($id, $p["version"]);
        self::assertSame([], $f->service->directory()["items"]);
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        self::assertCount(1, $s->sql->rows("sis_processor_settlements"));
    }

    public function testCancellationDuringProviderReadFencesLatePages(): void
    {
        $f = new ProcessorStatementFixture();
        $r = $f->start();
        $f->during = function () use ($f, $r): void {
            $f->imports->cancel(new EntityId($r["job"]["id"]));
        };
        self::assertSame("idle", $f->worker->runOne());
        $p = $f->service->show(new EntityId($r["id"]));
        self::assertSame(0, $p["row_count"]);
        self::assertSame("cancelled", $p["job"]["state"]);
        self::assertCount(
            1,
            $f->queue->notices($f->f->g->sis->access->actor, false),
        );
    }

    public function testChangedSecondPassFailsWithoutClaimingACompletedInventory(): void
    {
        $f = new ProcessorStatementFixture();
        $r = $f->start();
        self::assertSame("processed", $f->worker->runOne());
        $f->rows[0]["source_id"] = "ch_changed";
        self::assertSame("needs_attention", $f->worker->runOne());
        $p = $f->service->show(new EntityId($r["id"]));
        self::assertSame("checking", $p["phase"]);
        self::assertSame([], $p["items"]);
        self::assertSame("conflict", $p["job"]["error_code"]);
    }

    public function testUnsupportedEntriesAreExplicitEvenWhenTheInventoryTotalAgrees(): void
    {
        $f = new ProcessorStatementFixture();
        $f->rows[0]["type"] = "refund";
        $r = $f->start();
        $f->complete();
        self::assertSame(
            "unsupported",
            $f->service->show(new EntityId($r["id"]))["items"][0]["match"][
                "state"
            ],
        );
    }

    public function testWorkerRechecksDutiesAfterProviderReadAndRollsBackPage(): void
    {
        $f = new ProcessorStatementFixture();
        $r = $f->start();
        $s = $f->f->g->sis;
        $f->during = function () use ($f, $s): void {
            $p = $s->sql->one("sis_access_permissions", [
                "name" => "sis:payments:reconcile",
            ]);
            $f->f->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($p["id"]),
                false,
            );
        };
        self::assertSame("needs_attention", $f->worker->runOne());
        self::assertSame(
            "permission",
            $f->queue->job(new EntityId($r["job"]["id"]))["error_code"],
        );
        self::assertSame(
            [],
            $f->store->load(new EntityId($r["id"]), $s->access->actor)["rows"],
        );
        $this->expectException(AccessDeniedException::class);
        $f->service->show(new EntityId($r["id"]));
    }

    public function testRepeatedRequestReusesTheOwnedInventoryWithoutAnotherJobOrProviderRead(): void
    {
        $f = new ProcessorStatementFixture();
        $r = $f->start();
        self::assertSame($r, $f->start());
        self::assertSame(0, $f->calls);
        self::assertCount(1, $f->f->g->sis->sql->rows("sis_import_jobs"));
        $this->expectException(AccessDeniedException::class);
        $f->store->load(new EntityId($r["id"]), EntityId::generate());
    }

    public function testStartedReadReturnsTheQueuedStatementAndRecordsNothing(): void
    {
        $f = new ProcessorStatementFixture();
        $s = $f->f->g->sis;
        try {
            $f->service->started($f->f->g->connection, "po_fictional");
            self::fail("A statement that was never started must not be found.");
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $r = $f->start();
        $tables = [
            "sis_history_events",
            "sis_history_operations",
            "sis_audit",
            "sis_processor_statements",
            "sis_import_jobs",
            "sis_import_artifacts",
        ];
        $before = array_map(static fn(string $table): array => $s->sql->rows($table), $tables);
        self::assertSame($r, $f->service->started($f->f->g->connection, "po_fictional"));
        self::assertSame($before, array_map(static fn(string $table): array => $s->sql->rows($table), $tables));
        self::assertSame(0, $f->calls);
        $s->access->actor = $s->user();
        $this->expectException(AccessDeniedException::class);
        $f->service->started($f->f->g->connection, "po_fictional");
    }

    public function testCompletionAuditFailureRollsBackTheLastPageAndEmitsOnlyAttentionNotice(): void
    {
        $audit = new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                if ($action === "import.completed") {
                    throw new \RuntimeException(
                        "Fictional required audit failure.",
                    );
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f = new ProcessorStatementFixture(audit: $audit);
        $r = $f->start();
        self::assertSame("processed", $f->worker->runOne());
        self::assertSame("needs_attention", $f->worker->runOne());
        $p = $f->service->show(new EntityId($r["id"]));
        self::assertSame("checking", $p["phase"]);
        self::assertSame(0, $p["checked"]);
        self::assertSame(
            "needs_attention",
            $f->queue->notices($f->f->g->sis->access->actor, false)[0]["state"],
        );
    }

    public function testFiveThousandEntryLimitRejectsTheEntireOverflowPage(): void
    {
        $f = new ProcessorStatementFixture(5001);
        $r = $f->start();
        $id = new EntityId($r["id"]);
        $actor = $f->f->g->sis->access->actor;
        $p = $f->store->load($id, $actor);
        $p["rows"] = array_slice($f->rows, 0, 4999);
        $p["cursor"] = $f->rows[4998]["transaction_id"];
        $p["net_minor"] = 4999 * 12000;
        $f->store->save($p, $p["version"]);
        self::assertSame("needs_attention", $f->worker->runOne());
        self::assertCount(4999, $f->store->load($id, $actor)["rows"]);
    }

    public function testDuplicateProviderEntriesCannotCompleteAStatementEvenWithBalancedAmounts(): void
    {
        $f = new ProcessorStatementFixture(2);
        $r = $f->start();
        $f->rows[1]["transaction_id"] = $f->rows[0]["transaction_id"];
        self::assertSame("needs_attention", $f->worker->runOne());
        self::assertSame(
            0,
            $f->service->show(new EntityId($r["id"]))["row_count"],
        );
    }

    public function testChangedConnectionAfterProviderReadCannotAcceptThePreparedPage(): void
    {
        $f = new ProcessorStatementFixture();
        $r = $f->start();
        $f->during = function () use ($f): void {
            $g = $f->f->g;
            $g->save('connection', array_replace($g->input, [
                'id' => $g->connection->value, 'version' => 1, 'asset_id' => $g->other->value,
            ]));
        };
        self::assertSame('needs_attention', $f->worker->runOne());
        self::assertSame(0, $f->service->show(new EntityId($r['id']))['row_count']);
        self::assertSame('conflict', $f->queue->job(new EntityId($r['job']['id']))['error_code']);
    }

    public function testTheBankDecisionIsMatchedSeparatelyFromUnreconciledPaymentEntries(): void
    {
        $f = new ProcessorStatementFixture();
        $r = $f->start();
        $f->complete();
        $f->f->provider->items[] = array_replace($f->f->source, [
            'transaction_id' => 'txn_payout', 'kind' => 'payout', 'source_id' => 'po_fictional',
            'payout_id' => 'po_fictional', 'payout_minor' => 12000, 'gross_minor' => -12000,
            'fee_minor' => 0, 'net_minor' => -12000, 'payment_id' => null, 'intent' => null,
        ]);
        $inspection = $f->f->service->inspect($f->f->g->connection, 'payout', 'po_fictional');
        $review = $f->f->service->review($inspection['source_token'], $f->f->input(), 'Fictional actual bank deposit.');
        $saved = $f->f->service->confirm($review['review_token']);
        $page = $f->service->show(new EntityId($r['id']));
        self::assertSame('matched', $page['bank_match']['state']);
        self::assertSame($saved['id'], $page['bank_match']['id']);
        self::assertSame('unmatched', $page['items'][0]['match']['state']);
    }
}
