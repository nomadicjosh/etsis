<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use Domain\Scheduling\Service\OnlineMeetingConnections;
use Domain\Scheduling\Service\OnlineMeetingData;
use Domain\Scheduling\Service\OnlineMeetingGateway;
use Domain\Scheduling\Service\OnlineMeetingGateways;
use Domain\Scheduling\Service\OnlineMeetingLocks;
use Domain\Scheduling\Service\OnlineMeetingPlanner;
use Domain\Scheduling\Service\OnlineMeetingPolicies;
use Domain\Scheduling\Service\OnlineMeetingReconciliation;
use Domain\Scheduling\Service\OnlineMeetingSource;
use Domain\Scheduling\Service\OnlineMeetingWorker;
use Domain\Scheduling\TimeSlot;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Conferencing\MeetingGateways;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlBookingCategoryRepository;
use Infrastructure\Persistence\Repository\SqlBookingRepository;
use Infrastructure\Persistence\Repository\SqlOnlineMeetingRepository;
use Infrastructure\Persistence\Repository\SqlRoomRepository;

final class OnlineMeetingsFixture
{
    public AcademicTimetableFixture $school;
    public SqlOnlineMeetingRepository $repository;
    public OnlineMeetingData $data;
    public OnlineMeetingConnections $connections;
    public OnlineMeetingSource $source;
    public OnlineMeetingPlanner $planner;
    public OnlineMeetingPolicies $policies;
    public \Domain\Scheduling\Service\OnlineMeetingHosts $hosts;
    public OnlineMeetingWorker $worker;
    public OnlineMeetingReconciliation $reconciliation;
    public FictionalMeetingGateway $gateway;
    public EntityId $connection;
    /** @param ?callable(SisFixture,EntityId):void $beforePublish */
    public function __construct(
        ?OnlineMeetingGateways $other = null,
        ?callable $beforePublish = null,
    ) {
        require_once __DIR__ . "/FictionalMeetingGateway.php";
        require_once __DIR__ . "/AcademicTimetableFixture.php";
        $this->school = new AcademicTimetableFixture(null, $beforePublish);
        $f = $this->school->sis;
        $role = $f->sql->one("sis_access_roles", [
            "name" => "super",
            "is_system" => 1,
        ]);
        $f->sql->insert("sis_access_user_roles", [
            "id" => EntityId::generate()->value,
            "role_id" => $role["id"],
            "user_id" => $f->access->actor->value,
        ]);
        $this->repository = $r = new SqlOnlineMeetingRepository($f->sql);
        $this->data = $data = new OnlineMeetingData($f->dropCipher);
        $this->gateway = $gateway = new FictionalMeetingGateway();
        $factory = new class ($gateway, $other) implements OnlineMeetingGateways
        {
            public function __construct(
                private OnlineMeetingGateway $gateway,
                private ?OnlineMeetingGateways $other,
            ) {
            }
            public function prepare(
                string $provider,
                array $input,
                ?array $old = null,
            ): array {
                return new MeetingGateways()->prepare($provider, $input, $old);
            }
            public function make(
                string $provider,
                array $credentials,
            ): OnlineMeetingGateway {
                return $provider === "bbb" && $this->other !== null
                ? $this->other->make($provider, $credentials)
                : $this->gateway;
            }
        };
        $permissions = new SqlAccessRepository($f->sql);
        $this->connections = $connections = new OnlineMeetingConnections(
            $r,
            $data,
            $factory,
            $permissions,
            $f->access,
            $f->transactions,
            $f->audit,
            $f->clock,
        );
        $this->hosts = $hosts = new \Domain\Scheduling\Service\OnlineMeetingHosts(
            $r,
            $data,
            $connections,
            $f->admissions,
            new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
                $f->sql,
                $f->admissions,
                new \Infrastructure\Identity\RandomInstitutionalIdGenerator(),
            ),
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository(
                $f->sql,
            ),
            $permissions,
            $f->access,
            $f->transactions,
            $f->audit,
            $f->clock,
        );
        $this->source = $source = new OnlineMeetingSource(
            new SqlBookingRepository($f->sql),
            $f->bookingSections(),
            new \Domain\Registration\Service\RetainedSectionReader(
                $this->school->history,
            ),
        );
        $this->planner = $planner = new OnlineMeetingPlanner(
            $r,
            $data,
            $connections,
            $hosts,
            $source,
            $f->clock,
        );
        $this->policies = new OnlineMeetingPolicies(
            $r,
            $data,
            $connections,
            $hosts,
            $source,
            $permissions,
            $f->transactions,
            $f->audit,
            new \Infrastructure\Persistence\SqlActorDirectory($f->sql),
            $f->clock,
        );
        $locks = new class implements OnlineMeetingLocks {
            private bool $busy = false;
            public function exclusively(EntityId $id, callable $work): mixed
            {
                if ($this->busy) {
                    throw new \RuntimeException();
                }
                $this->busy = true;
                try {
                    return $work();
                } finally {
                    $this->busy = false;
                }
            }
        };
        $this->worker = new OnlineMeetingWorker(
            $r,
            $data,
            $connections,
            $hosts,
            $planner,
            $source,
            $locks,
            $permissions,
            $f->transactions,
            $f->audit,
        );
        $this->reconciliation = new OnlineMeetingReconciliation(
            $r,
            $data,
            $connections,
            $hosts,
            $source,
            $planner,
            $locks,
            $permissions,
            $f->transactions,
            $f->audit,
        );
        $this->school->bookings = new \Domain\Scheduling\Service\BookingService(
            new SqlBookingRepository($f->sql),
            $f->access,
            $f->transactions,
            $f->audit,
            new SqlRoomRepository($f->sql),
            $f->clock,
            new SqlBookingCategoryRepository($f->sql),
            $f->bookingSections(),
            $planner,
        );
        $this->connection = new EntityId(
            $connections->save(
                null,
                0,
                EntityId::generate(),
                "zoom",
                "Fictional Zoom",
                true,
                15,
                [
                    "account_id" => "fictional-account",
                    "client_id" => "fictional-client",
                    "client_secret" => "fictional-secret",
                ],
                "Fictional provider setup",
            )["id"],
        );
        $hostReview = $hosts->review(
            $this->school->student->personId,
            $this->connection,
            0,
            "fictional-host",
            true,
            "Fictional faculty host qualification",
        );
        $hosts->commit(
            $this->school->student->personId,
            $hostReview["review_token"],
        );
        $review = $this->policies->review(
            $this->school->section->id,
            0,
            true,
            $this->connection,
            "Fictional host qualification",
        );
        $this->policies->commit(
            $this->school->section->id,
            $review["review_token"],
        );
        $gateway->calls = [];
    }
    public function book(bool $approve = true): \Domain\Scheduling\Booking
    {
        $b = $this->school->bookings->request(
            null,
            "Private fictional purpose",
            [
                new TimeSlot(
                    new DateTimeImmutable("2026-08-10T10:00:00-07:00"),
                    new DateTimeImmutable("2026-08-10T11:00:00-07:00"),
                ),
            ],
            section: $this->school->section->id,
        );
        return $approve ? $this->school->bookings->approve($b->id, 0) : $b;
    }
    public function job(\Domain\Scheduling\Booking $b): array
    {
        return $this->repository->booking($b->id)[0];
    }
}
