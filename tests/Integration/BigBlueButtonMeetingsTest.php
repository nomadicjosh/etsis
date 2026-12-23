<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Registration\Service\PublishedSectionMeetingPlanReader;
use Domain\Scheduling\Service\OnlineMeetingJoin;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\FictionalBigBlueButton;
use Tests\Support\OnlineMeetingsFixture;

final class BigBlueButtonMeetingsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/FictionalBigBlueButton.php";
        require_once dirname(__DIR__) . "/Support/OnlineMeetingsFixture.php";
    }
    private function fixture(): array
    {
        $server = new FictionalBigBlueButton();
        $f = new OnlineMeetingsFixture($server->factory());
        $f->connection = new EntityId(
            $f->connections->save(
                null,
                0,
                EntityId::generate(),
                "bbb",
                "Fictional classroom server",
                true,
                15,
                FictionalBigBlueButton::credentials(),
                "Qualified fictional server",
            )["id"],
        );
        $review = $f->policies->review(
            $f->school->section->id,
            1,
            true,
            $f->connection,
            "Assigned SIS instructor",
        );
        $f->policies->commit($f->school->section->id, $review["review_token"]);
        $server->calls = [];
        return [$f, $server];
    }
    public function testAutomaticPersonBindingAndEditableMaskedSettingsDoNotInventProviderAccounts(): void
    {
        [$f, $server] = $this->fixture();
        $s = $f->school->sis;
        $binding = $f->hosts->binding($s->access->actor, $f->connection);
        self::assertNull($binding["host_link_id"]);
        self::assertSame(
            $f->school->student->personId->value,
            $binding["person_id"],
        );
        self::assertSame(
            hash("sha256", "etsis-host:" . $s->access->actor->value),
            $binding["host"]["id"],
        );
        self::assertNull(
            $f->repository->host($f->school->student->personId, $f->connection),
        );
        self::assertSame([], $server->calls);
        $saved = $f->connections->save(
            $f->connection,
            1,
            EntityId::generate(),
            "bbb",
            "Renamed server",
            false,
            20,
            [],
            "Pause new meetings",
        );
        self::assertSame(60, $saved["prepare_before_minutes"]);
        self::assertSame("8.8.8.8", $saved["server_address"]);
        self::assertStringNotContainsString(
            FictionalBigBlueButton::SECRET,
            json_encode($saved),
        );
        self::assertStringNotContainsString(
            FictionalBigBlueButton::SECRET,
            $f->repository->connection($f->connection)["protected_data"],
        );
        self::assertSame(
            FictionalBigBlueButton::SECRET,
            $f->connections->private($f->connection)[1]["credentials"][
                "shared_secret"
            ],
        );
        $this->expectException(\InvalidArgumentException::class);
        $f->connections->save(
            $f->connection,
            2,
            EntityId::generate(),
            "bbb",
            "Too short",
            true,
            120,
            ["prepare_before_minutes" => 60],
            "Invalid opening window",
        );
    }
    public function testRoomPreparationIsDeferredAndExactRoomEndsAtScheduledEndWithoutChangingHistory(): void
    {
        [$f, $server] = $this->fixture();
        $s = $f->school->sis;
        $s->clock->time = new DateTimeImmutable("2026-08-10T07:00:00-07:00");
        $b = $f->book();
        $before = \EventStoreFixture::historyDigest($s->sql);
        self::assertSame(0, $f->worker->run()["processed"]);
        self::assertSame([], $server->calls);
        $s->clock->time = new DateTimeImmutable("2026-08-10T09:00:00-07:00");
        $server->before = static function () use ($s): void {
            self::assertFalse($s->connection->pdo->inTransaction());
        };
        self::assertSame(1, $f->worker->run()["processed"]);
        self::assertSame("ready", $f->job($b)["state"]);
        self::assertSame("2026-08-10T18:00:00.000000Z", $f->job($b)["next_at"]);
        self::assertCount(1, $server->rooms);
        self::assertSame(0, $f->worker->run()["processed"]);
        $s->clock->time = new DateTimeImmutable("2026-08-10T11:00:00-07:00");
        self::assertSame(1, $f->worker->run()["processed"]);
        self::assertSame("removed", $f->job($b)["state"]);
        self::assertSame([], $server->rooms);
        self::assertSame($before, \EventStoreFixture::historyDigest($s->sql));
    }
    private function join(OnlineMeetingsFixture $f): OnlineMeetingJoin
    {
        $s = $f->school->sis;
        return new OnlineMeetingJoin(
            $f->repository,
            $f->data,
            $f->connections,
            $f->source,
            $f->school->service(),
            $s->access,
            $s->clock,
            new PublishedSectionMeetingPlanReader(
                $f->school->plans,
                $f->school->history,
            ),
            $f->hosts,
        );
    }
    public function testOwnerLaunchUsesRetainedInstructorAsModeratorAndEnrolledStudentAsViewer(): void
    {
        [$f, $server] = $this->fixture();
        $s = $f->school->sis;
        $b = $f->book();
        $f->worker->run();
        $f->school->publish();
        $join = $this->join($f);
        $open = $join->open($s->term, $b->occurrences[0]->id);
        self::assertTrue($open["launch"]);
        self::assertNull($open["join_url"]);
        parse_str(
            parse_url(
                $join->launch($s->term, $b->occurrences[0]->id),
                PHP_URL_QUERY,
            ),
            $host,
        );
        self::assertSame("MODERATOR", $host["role"]);
        $viewerUser = $s->user();
        $viewer = $s->student($viewerUser);
        $s->service->register($viewer->id, $f->school->section->id, true);
        $s->access->actor = $viewerUser;
        $s->access->staff = false;
        parse_str(
            parse_url(
                $join->launch($s->term, $b->occurrences[0]->id),
                PHP_URL_QUERY,
            ),
            $student,
        );
        self::assertSame("VIEWER", $student["role"]);
        self::assertSame("true", $student["guest"]);
        self::assertNotSame($host["userID"], $student["userID"]);
        self::assertArrayNotHasKey("email", $student);
        self::assertStringNotContainsString(
            $viewer->id->value,
            json_encode($server->calls),
        );
        $s->access->actor = $s->user();
        $s->access->staff = true;
        $this->expectException(AccessDeniedException::class);
        $join->launch($s->term, $b->occurrences[0]->id);
    }
    public function testUnknownCreateCanBeAdoptedWithoutResendingAndCanceledResultIsCleanedUp(): void
    {
        [$f, $server] = $this->fixture();
        $b = $f->book();
        $server->loseCreateResponse = true;
        $f->worker->run();
        $job = $f->job($b);
        self::assertSame("uncertain", $job["state"]);
        $f->worker->run();
        self::assertSame(
            1,
            count(
                array_filter(
                    $server->calls,
                    static fn($c) => $c["method"] === "create",
                ),
            ),
        );
        $id = new EntityId($job["id"]);
        $remoteId = array_key_first($server->rooms);
        $otherRequest = EntityId::generate()->value;
        $otherId = "etsis-" . hash("sha256", $otherRequest);
        $server->rooms[$otherId] = $server->rooms[$remoteId];
        $server->rooms[$otherId]["meetingID"] = $otherId;
        $server->rooms[$otherId]["metadata"]["etsis_request"] = $otherRequest;
        try {
            $f->reconciliation->review(
                $id,
                (int) $job["version"],
                "adopt",
                $otherId,
                false,
                "Wrong create attempt",
            );
            self::fail("Another attempt was adopted.");
        } catch (\Domain\Scheduling\Exception\OnlineMeetingException) {
            self::assertSame("uncertain", $f->job($b)["state"]);
        }
        unset($server->rooms[$otherId]);
        $review = $f->reconciliation->review(
            $id,
            (int) $job["version"],
            "adopt",
            $remoteId,
            false,
            "Verified exact fictional room",
        );
        $f->reconciliation->commit($id, $review["review_token"]);
        self::assertSame("ready", $f->job($b)["state"]);
        $f->school->bookings->cancel($b->id, $b->version);
        $f->worker->run();
        self::assertSame("removed", $f->job($b)["state"]);
        self::assertSame([], $server->rooms);
    }
    public function testCancellationDuringCreateKeepsOriginalReceiptAndNeverRecreatesMissingReadyRoom(): void
    {
        [$f, $server] = $this->fixture();
        $b = $f->book();
        $server->before = static function (string $method) use ($f, $b): void {
            if ($method === "create") {
                $f->school->bookings->cancel($b->id, $b->version);
            }
        };
        $f->worker->run();
        self::assertSame("deleting", $f->job($b)["state"]);
        self::assertNotNull($f->data->open($f->job($b))["remote"]["uuid"]);
        $server->before = null;
        $f->worker->run();
        self::assertSame([], $server->rooms);
        $another = $f->book();
        $f->worker->run();
        $f->school->publish();
        $server->rooms = [];
        $before = count($server->calls);
        try {
            $this->join($f)->launch(
                $f->school->sis->term,
                $another->occurrences[0]->id,
            );
            self::fail("Missing ready room was launched.");
        } catch (\Domain\Scheduling\Exception\OnlineMeetingException) {
            self::assertSame(
                ["getMeetingInfo"],
                array_column(array_slice($server->calls, $before), "method"),
            );
        }
    }
}
