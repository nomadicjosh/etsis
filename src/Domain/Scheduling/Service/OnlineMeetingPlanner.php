<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Scheduling\Exception\OnlineMeetingException;
use DateTimeZone;
use Domain\Scheduling\Booking;
use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Local intent only, inside the booking transaction. Configuration changes never backfill old bookings. */
final readonly class OnlineMeetingPlanner
{
    public function __construct(
        private OnlineMeetingRepository $repository,
        private OnlineMeetingData $data,
        private OnlineMeetingConnections $connections,
        private OnlineMeetingHosts $hosts,
        private OnlineMeetingSource $source,
        private Clock $clock,
    ) {
    }
    public function at(string $change = ""): string
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone("UTC"));
        return ($change === "" ? $now : $now->modify($change))->format(
            "Y-m-d\TH:i:s.u\Z",
        );
    }
    public function planned(Booking $booking, EntityId $actor): void
    {
        if ($booking->sectionPublicationId === null) {
            return;
        }
        $r = $this->repository->policy(
            $this->source->route($booking->sectionPublicationId),
        );
        if ($r === null) {
            return;
        }
        $policy = $this->data->open($r);
        if (!$policy["enabled"]) {
            return;
        }
        $offering = $this->source->offering($booking->sectionPublicationId);
        [$connection, $configuration] = $this->connections->private(
            new EntityId($policy["connection_id"]),
            true,
        );
        if (!$configuration["enabled"]) {
            return;
        }
        try {
            $binding = $this->hosts->binding(
                new EntityId($offering["faculty_user_id"]),
                new EntityId($policy["connection_id"]),
            );
            if (
                $binding["host"]["account_hash"] !==
                $configuration["account_hash"]
            ) {
                throw new OnlineMeetingException("host");
            }
        } catch (OnlineMeetingException) {
            throw new \Domain\Shared\Exception\ValidationException([
                [
                    "field" => "section_id",
                    "message" => trans(
                        "Link the assigned instructor to this provider on their person record " .
                            "before planning online meetings.",
                    ),
                ],
            ]);
        }
        $policy = array_replace($policy, $binding, [
            "faculty_user_id" => $offering["faculty_user_id"],
        ]);
        $alternates = $this->alternates(
            $booking->sectionPublicationId,
            new EntityId($policy["connection_id"]),
            $connection["provider"],
            $configuration["account_hash"],
            $binding["host"]["id"],
        );
        if ($alternates !== []) {
            $policy["alternative_hosts"] = $alternates;
        }
        $policy["preparation_minutes"] =
        $configuration["credentials"]["prepare_before_minutes"] ?? 0;
        foreach ($booking->occurrences as $occurrence) {
            if (
                $occurrence->cancelledAt !== null ||
                $occurrence->time->endsAt <= $this->clock->now()
            ) {
                continue;
            }
            $id = EntityId::generate();
            $row = [
                "id" => $id->value,
                "booking_id" => $booking->id->value,
                "connection_id" => $connection["id"],
                "occurrence_id" => $occurrence->id->value,
                "section_id" => $offering["section_id"],
                "version" => 1,
                "state" =>
                    $booking->status === "approved" ? "pending" : "waiting",
                "desired" => "active",
                "requested_by" => $actor->value,
                "next_at" =>
                    $connection["provider"] === "bbb"
                        ? max(
                            $this->at(),
                            $occurrence->time->startsAt
                                ->modify(
                                    "-" .
                                        $policy["preparation_minutes"] .
                                        " minutes",
                                )
                                ->setTimezone(new DateTimeZone("UTC"))
                                ->format("Y-m-d\TH:i:s.u\Z"),
                        )
                        : $this->at(),
                "lease_token" => null,
                "operation_id" => null,
                "created_at" => $this->at(),
                "updated_at" => $this->at(),
            ];
            $d = [
                "source" => $this->source->occurrence(
                    $offering,
                    $booking,
                    $occurrence,
                ),
                "binding" => $policy,
                "remote" => null,
                "attempts" => [],
                "failure" => null,
                "resolution" => null,
            ];
            $row["protected_data"] = $this->data->seal($row, $d);
            $this->repository->add($row);
        }
    }
    /**
     * Team teaching: provider hosts of the offering's additional instructors, captured with the booking like the
     * primary host. Only Zoom accepts alternative hosts; an instructor without an enabled link on this connection
     * simply joins with the class link.
     * @return list<string>
     */
    private function alternates(
        EntityId $publication,
        EntityId $connection,
        string $provider,
        string $account,
        string $primary,
    ): array {
        if ($provider !== "zoom") {
            return [];
        }
        $hosts = [];
        foreach ($this->source->instructors($publication) as $instructor) {
            try {
                $binding = $this->hosts->binding(
                    new EntityId($instructor["user_id"]),
                    $connection,
                );
            } catch (OnlineMeetingException) {
                continue;
            }
            if (
                $binding["person_id"] === $instructor["person_id"] &&
                $binding["host"]["account_hash"] === $account &&
                $binding["host"]["id"] !== $primary
            ) {
                $hosts[$binding["host"]["id"]] = true;
            }
        }
        $hosts = array_keys($hosts);
        sort($hosts, SORT_STRING);
        return array_slice($hosts, 0, 20);
    }
    public function changed(Booking $booking): void
    {
        foreach ($this->repository->booking($booking->id) as $row) {
            $d = $this->data->open($row);
            $occurrence = $booking->occurrence(
                new EntityId($row["occurrence_id"]),
            );
            $old = (int) $row["version"];
            if (
                $booking->status === "cancelled" ||
                $occurrence->cancelledAt !== null
            ) {
                $row["desired"] = "removed";
                if ($d["remote"] !== null) {
                    $row["state"] = "deleting";
                } elseif (
                    !in_array($row["state"], ["creating", "uncertain"], true)
                ) {
                    $row["state"] = "removed";
                }
                $row["next_at"] = $this->at();
            } elseif (
                $booking->status === "approved" &&
                $row["state"] === "waiting"
            ) {
                $row["state"] = "pending";
                $row["next_at"] = max($row["next_at"], $this->at());
            } else {
                continue;
            }
            $row["version"] = $old + 1;
            $row["updated_at"] = $this->at();
            $row["protected_data"] = $this->data->seal($row, $d);
            $this->repository->save($row, $old);
        }
    }
}
