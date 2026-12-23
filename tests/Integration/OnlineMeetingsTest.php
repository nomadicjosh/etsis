<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Scheduling\Service\AcademicTimetableService;
use Domain\Scheduling\Service\OnlineMeetingJoin;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAcademicTimetableRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\OnlineMeetingsFixture;

final class OnlineMeetingsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/OnlineMeetingsFixture.php";
    }
    public function testSettingsAreEditableEncryptedMaskedAndVersionedWithoutEnvironmentCredentials(): void
    {
        $f = new OnlineMeetingsFixture();
        $c = $f->connections->listing()["items"][0];
        self::assertSame("Fictional Zoom", $c["label"]);
        self::assertStringNotContainsString(
            "fictional-secret",
            json_encode($c),
        );
        self::assertStringNotContainsString(
            "fictional-secret",
            $f->repository->connection($f->connection)["protected_data"],
        );
        $op = EntityId::generate();
        $changed = $f->connections->save(
            $f->connection,
            1,
            $op,
            "zoom",
            "Renamed Zoom",
            false,
            20,
            [],
            "Rotate settings",
        );
        self::assertSame(2, $changed["version"]);
        self::assertSame($changed, $f->connections->saved($op));
        self::assertStringNotContainsString("fictional-secret", json_encode($f->connections->saved($op)));
        try {
            $f->connections->saved(EntityId::generate());
            self::fail("An unknown operation has no saved connection.");
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        self::assertFalse($changed["enabled"]);
        self::assertSame(
            $changed,
            $f->connections->save(
                $f->connection,
                1,
                $op,
                "zoom",
                "Renamed Zoom",
                false,
                20,
                [],
                "Rotate settings",
            ),
        );
        self::assertSame(
            "fictional-secret",
            $f->connections->private($f->connection)[1]["credentials"][
                "client_secret"
            ],
        );
        $this->expectException(ConcurrentModificationException::class);
        $f->connections->save(
            $f->connection,
            1,
            EntityId::generate(),
            "zoom",
            "Stale",
            true,
            15,
            [],
            "Stale version",
        );
    }
    public function testBookingStagesWorkAtomicallyAndWorkerCreatesOnlyAfterApprovalOutsideTransactions(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book(false);
        self::assertSame("waiting", $f->job($b)["state"]);
        self::assertSame([], $f->gateway->calls);
        self::assertSame(0, $f->worker->run()["processed"]);
        $f->school->bookings->approve($b->id, 0);
        $f->gateway->beforeCreate = function () use ($f): void {
            self::assertFalse(
                $f->school->sis->connection->pdo->inTransaction(),
            );
        };
        self::assertSame(1, $f->worker->run()["processed"]);
        self::assertSame(["host", "create"], $f->gateway->calls);
        self::assertSame("ready", $f->job($b)["state"]);
        self::assertSame(0, $f->worker->run()["processed"]);
        self::assertStringNotContainsString(
            "Private fictional purpose",
            json_encode($f->gateway->remote),
        );
    }
    public function testCancelDuringCreatePreservesAcceptedReceiptThenRemovesThatMeeting(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->gateway->beforeCreate = fn() => $f->school->bookings->cancel(
            $b->id,
            $b->version,
        );
        $f->worker->run();
        self::assertSame("deleting", $f->job($b)["state"]);
        self::assertSame(
            "12345678901",
            $f->data->open($f->job($b))["remote"]["id"],
        );
        $f->worker->run();
        self::assertSame("removed", $f->job($b)["state"]);
        self::assertNull($f->data->open($f->job($b))["remote"]["join_url"]);
        self::assertSame(["host", "create", "remove"], $f->gateway->calls);
    }
    public function testUncertainCreateIsNotRepeatedAndCanBeAdoptedWithReasonAndIdempotentConfirmation(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->gateway->uncertain = true;
        $f->worker->run();
        $job = $f->job($b);
        self::assertSame("uncertain", $job["state"]);
        $f->school->sis->clock->time = $f->school->sis->clock->time->modify(
            "+5 minutes",
        );
        $f->worker->run();
        self::assertSame(["host", "create"], $f->gateway->calls);
        $id = new EntityId($job["id"]);
        $review = $f->reconciliation->review(
            $id,
            (int) $job["version"],
            "adopt",
            "12345678901",
            false,
            "Verified exact provider session",
        );
        self::assertStringNotContainsString("join_url", json_encode($review));
        $f->reconciliation->commit($id, $review["review_token"]);
        self::assertSame("ready", $f->job($b)["state"]);
        self::assertSame(
            ["saved" => true],
            $f->reconciliation->commit($id, $review["review_token"]),
        );
        self::assertSame(
            "Verified exact provider session",
            $f->data->open($f->job($b))["resolution"]["reason"],
        );
    }
    public function testInterruptedSendingIsUncertainAndRoutingTamperingCannotTriggerCreate(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $row = $f->job($b);
        $old = (int) $row["version"];
        $d = $f->data->open($row);
        $row["state"] = "creating";
        $row["version"]++;
        $row["protected_data"] = $f->data->seal($row, $d);
        $f->repository->save($row, $old);
        $f->worker->run();
        self::assertSame("uncertain", $f->job($b)["state"]);
        $f->school->sis->sql->update(
            "sis_online_meetings",
            ["state" => "pending"],
            ["id" => $row["id"]],
        );
        self::assertSame(1, $f->worker->run()["pending"]);
        self::assertSame([], $f->gateway->calls);
    }
    public function testCurrentPermissionsAndConfigurationAreRecheckedAfterHostPreflight(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->gateway->beforeHost = fn() => $f->school->sis->sql->execute(
            "DELETE FROM sis_access_user_roles WHERE user_id = ?",
            [$f->school->sis->access->actor->value],
        );
        $f->worker->run();
        self::assertSame("blocked", $f->job($b)["state"]);
        self::assertSame(["host"], $f->gateway->calls);
        $this->expectException(AccessDeniedException::class);
        $f->connections->listing();
    }
    public function testProviderAccountCannotChangeAfterIntentWhileSecretRotationAndDisabledCleanupWork(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->worker->run();
        try {
            $f->connections->save(
                $f->connection,
                1,
                EntityId::generate(),
                "zoom",
                "Other account",
                true,
                15,
                ["account_id" => "another-account"],
                "Different account",
            );
            self::fail("Referenced provider ownership was replaced.");
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
        $f->connections->save(
            $f->connection,
            1,
            EntityId::generate(),
            "zoom",
            "Rotated",
            false,
            15,
            ["client_secret" => "fictional-rotated-secret"],
            "Rotate and pause creation",
        );
        $f->school->bookings->cancel($b->id, $b->version);
        $f->worker->run();
        self::assertSame("removed", $f->job($b)["state"]);
    }
    public function testPrivateJoinRequiresPublishedSessionAndWindowWithoutExportingLinks(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->worker->run();
        $f->school->publish();
        $sis = $f->school->sis;
        $timetable = new AcademicTimetableService(
            new SqlAcademicTimetableRepository($sis->sql),
            new \Domain\Registration\Service\PublishedSectionMeetingPlanReader(
                $f->school->plans,
                $f->school->history,
            ),
            $sis->access,
            $sis->clock,
            $f->repository,
        );
        $join = new OnlineMeetingJoin(
            $f->repository,
            $f->data,
            $f->connections,
            $f->source,
            $timetable,
            $sis->access,
            $sis->clock,
            new \Domain\Registration\Service\PublishedSectionMeetingPlanReader(
                $f->school->plans,
                $f->school->history,
            ),
            $f->hosts,
        );
        $sis->access->staff = false;
        $result = $timetable->timetable($sis->term);
        self::assertTrue($result["items"][0]["online_meeting"]);
        self::assertStringNotContainsString("zoom.us", json_encode($result));
        self::assertStringNotContainsString(
            "online_meeting",
            json_encode($timetable->calendar($sis->term)),
        );
        self::assertSame(
            "available",
            $join->open($sis->term, $b->occurrences[0]->id)["state"],
        );
        $sis->clock->time = new DateTimeImmutable("2026-08-10T09:44:00-07:00");
        self::assertNull(
            $join->open($sis->term, $b->occurrences[0]->id)["join_url"],
        );
        $sis->clock->time = new DateTimeImmutable("2026-08-10T11:00:00-07:00");
        self::assertSame(
            "ended",
            $join->open($sis->term, $b->occurrences[0]->id)["state"],
        );
        $sis->access->actor = EntityId::generate();
        $this->expectException(AccessDeniedException::class);
        $join->open($sis->term, $b->occurrences[0]->id);
    }
    public function testBookingRollbackDoesNotLeaveQueueWork(): void
    {
        $f = new OnlineMeetingsFixture();
        $sis = $f->school->sis;
        try {
            $sis->transactions->run(function () use ($f): void {
                $f->book();
                throw new \RuntimeException("Fictional rollback");
            });
        } catch (\RuntimeException) {
            self::assertSame([], $sis->sql->rows("sis_online_meetings", [], 1));
        }
        self::assertSame([], $f->gateway->calls);
    }
    public function testOnlyOneProviderOperationRunsEvenWithSeveralCandidates(): void
    {
        $f = new OnlineMeetingsFixture();
        $f->book();
        $f->book();
        self::assertSame(1, $f->worker->run()["processed"]);
        self::assertSame(
            1,
            count(
                array_filter(
                    $f->gateway->calls,
                    static fn($call) => $call === "create",
                ),
            ),
        );
    }
    public function testUncertainCanceledIntentNeedsAbsenceAttestationBeforeClosing(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->gateway->uncertain = true;
        $f->worker->run();
        $f->school->bookings->cancel($b->id, $b->version);
        $job = $f->job($b);
        $id = new EntityId($job["id"]);
        try {
            $f->reconciliation->review(
                $id,
                (int) $job["version"],
                "absent",
                "",
                false,
                "Unverified absence",
            );
            self::fail("Missing attestation was accepted.");
        } catch (\InvalidArgumentException) {
            self::assertSame("uncertain", $f->job($b)["state"]);
        }
        $f->gateway->remote = null; // Fictional operator checked the provider's actual account inventory.
        $review = $f->reconciliation->review(
            $id,
            (int) $job["version"],
            "absent",
            "",
            true,
            "Verified provider absence",
        );
        $f->reconciliation->commit($id, $review["review_token"]);
        self::assertSame("removed", $f->job($b)["state"]);
        self::assertTrue(
            $f->data->open($f->job($b))["attempts"][0]["resolution"][
                "attested_absent"
            ],
        );
        $f->worker->run();
        self::assertSame(["host", "create"], $f->gateway->calls);
    }

    public function testPreflightCancellationAndDisabledPolicyDoNotSendCreateRequests(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->gateway->beforeHost = fn() => $f->school->bookings->cancel(
            $b->id,
            $b->version,
        );
        $f->worker->run();
        self::assertSame("removed", $f->job($b)["state"]);
        self::assertSame(["host"], $f->gateway->calls);
        $f->gateway->beforeHost = null;
        $review = $f->policies->review(
            $f->school->section->id,
            1,
            false,
            $f->connection,
            "fictional-host",
            "Pause section meeting creation",
        );
        $f->policies->commit($f->school->section->id, $review["review_token"]);
        $new = $f->book();
        self::assertSame([], $f->repository->booking($new->id));
        self::assertSame(["host"], $f->gateway->calls);
    }

    public function testRescheduleQueuesSeparateReplacementAndRetainsOriginalRemovalReceipt(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $f->worker->run();
        $time = new \Domain\Scheduling\TimeSlot(
            new DateTimeImmutable("2026-08-10T12:00:00-07:00"),
            new DateTimeImmutable("2026-08-10T13:00:00-07:00"),
        );
        $review = $f->school->bookings->reviewReplacement(
            $b->id,
            $b->occurrences[0]->id,
            null,
            $time,
            $b->version,
        );
        $next = $f->school->bookings->replaceOccurrence(
            $b->id,
            $b->occurrences[0]->id,
            new EntityId($review["new_id"]),
            null,
            $time,
            $b->version,
            $review["revision"],
        );
        self::assertSame("deleting", $f->job($b)["state"]);
        self::assertSame("pending", $f->job($next)["state"]);
        self::assertSame(
            "12345678901",
            $f->data->open($f->job($b))["remote"]["id"],
        );
        self::assertNotSame($f->job($b)["id"], $f->job($next)["id"]);
    }
    public function testPendingConferenceIsObservedWithoutRecreatingAndExpiresAfterItsSession(): void
    {
        $f = new OnlineMeetingsFixture();
        $b = $f->book();
        $before = \EventStoreFixture::historyDigest($f->school->sis->sql);
        $f->gateway->pending = true;
        $f->worker->run();
        self::assertSame("provisioning", $f->job($b)["state"]);
        $f->gateway->remote["pending"] = false;
        $f->gateway->remote["join_url"] =
        "https://meet.google.com/abc-defg-hij";
        $f->school->sis->clock->time = $f->school->sis->clock->time->modify(
            "+1 minute",
        );
        $f->worker->run();
        self::assertSame("ready", $f->job($b)["state"]);
        self::assertSame(["host", "create", "meeting"], $f->gateway->calls);
        $f->school->sis->clock->time = new DateTimeImmutable(
            "2026-08-11T11:00:00-07:00",
        );
        $f->worker->run();
        self::assertSame("removed", $f->job($b)["state"]);
        self::assertSame(
            $before,
            \EventStoreFixture::historyDigest($f->school->sis->sql),
        );
    }
    public function testPersonHostIsReusedAcrossSectionsAndChangesOnlyFutureBookingBindings(): void
    {
        $f = new OnlineMeetingsFixture();
        $first = $f->book();
        $other = $f->school->addSection();
        $review = $f->policies->review(
            $other->id,
            0,
            true,
            $f->connection,
            "Reuse instructor mapping",
        );
        $f->policies->commit($other->id, $review["review_token"]);
        $second = $f->school->bookings->request(
            null,
            "Fictional other class",
            [$first->times()[0]],
            section: $other->id,
        );
        self::assertSame(
            $f->data->open($f->job($first))["binding"]["host_link_id"],
            $f->data->open($f->job($second))["binding"]["host_link_id"],
        );
        $f->gateway->hostId = "replacement-host";
        $p = $f->school->student->personId;
        $change = $f->hosts->review(
            $p,
            $f->connection,
            1,
            "replacement-host",
            true,
            "New instructor account",
        );
        $f->hosts->commit($p, $change["review_token"]);
        $future = $f->book();
        self::assertSame(
            "replacement-host",
            $f->data->open($f->job($future))["binding"]["host"]["id"],
        );
        self::assertSame(
            "fictional-host",
            $f->data->open($f->job($first))["binding"]["host"]["id"],
        );
        self::assertSame(1, count($f->hosts->view($p)["items"]));
    }

    public function testDisabledPersonHostBlocksPendingAndNewCreationWhileAcceptedCleanupStillWorks(): void
    {
        $f = new OnlineMeetingsFixture();
        $first = $f->book();
        $f->worker->run();
        $queued = $f->book();
        $person = $f->school->student->personId;
        $before = \EventStoreFixture::historyDigest($f->school->sis->sql);
        $review = $f->hosts->review(
            $person,
            $f->connection,
            1,
            "",
            false,
            "Disable departing instructor host",
        );
        $f->hosts->commit($person, $review["review_token"]);
        $f->worker->run();
        self::assertSame("blocked", $f->job($queued)["state"]);
        try {
            $f->book();
            self::fail("An unlinked instructor created new online work.");
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertTrue(true);
        }
        $f->school->bookings->cancel($first->id, $first->version);
        $f->worker->run();
        self::assertSame("removed", $f->job($first)["state"]);
        self::assertSame(
            $before,
            \EventStoreFixture::historyDigest($f->school->sis->sql),
        );
    }

    public function testProviderHostCannotBeLinkedToTwoPeopleAndReviewCannotMoveToAnotherPerson(): void
    {
        $f = new OnlineMeetingsFixture();
        $other = $f->school->sis->student($f->school->sis->user())->personId;
        $review = $f->hosts->review(
            $other,
            $f->connection,
            0,
            "fictional-host",
            true,
            "Other faculty setup",
        );
        try {
            $f->hosts->commit($other, $review["review_token"]);
            self::fail("Shared provider host accepted.");
        } catch (\InvalidArgumentException) {
            self::assertSame([], $f->hosts->view($other)["items"]);
        }
        $this->expectException(AccessDeniedException::class);
        $f->hosts->commit(
            $f->school->student->personId,
            $review["review_token"],
        );
    }

    public function testChangingPersonHostInvalidatesCapturedSectionReview(): void
    {
        $f = new OnlineMeetingsFixture();
        $review = $f->policies->review(
            $f->school->section->id,
            1,
            true,
            $f->connection,
            "Captured section host",
        );
        $f->gateway->hostId = "replacement-host";
        $person = $f->school->student->personId;
        $host = $f->hosts->review(
            $person,
            $f->connection,
            1,
            "replacement-host",
            true,
            "Changed account",
        );
        $f->hosts->commit($person, $host["review_token"]);
        $this->expectException(ConcurrentModificationException::class);
        $f->policies->commit($f->school->section->id, $review["review_token"]);
    }
}
