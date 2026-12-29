<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use DateTimeImmutable;
use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/** Explicit private join from the signed-in person's verified current timetable. */
final readonly class OnlineMeetingJoin
{
    public function __construct(
        private OnlineMeetingRepository $repository,
        private OnlineMeetingData $data,
        private OnlineMeetingConnections $connections,
        private OnlineMeetingSource $source,
        private AcademicTimetableService $timetable,
        private StudentAccess $access,
        private Clock $clock,
        private \Domain\Registration\Service\PublishedSectionMeetingPlanReader $plans,
        private OnlineMeetingHosts $hosts,
    ) {
    }
    private function own(
        EntityId $term,
        EntityId $occurrence,
        array $row,
        array $d,
    ): void {
        $date = new DateTimeImmutable($d["source"]["starts_at"])
            ->setTimezone($this->clock->now()->getTimezone())
            ->format("Y-m-d");
        $timetable = $this->timetable->timetable($term, $date);
        $found = false;
        foreach ($timetable["items"] as $meeting) {
            if (
                $meeting["id"] === $occurrence->value &&
                $meeting["section_id"] === $row["section_id"] &&
                new DateTimeImmutable($meeting["starts_at"]) ==
                    new DateTimeImmutable($d["source"]["starts_at"]) &&
                new DateTimeImmutable($meeting["ends_at"]) ==
                    new DateTimeImmutable($d["source"]["ends_at"])
            ) {
                $found = true;
            }
        }
        $plan = $this->plans->read(new EntityId($row["section_id"]));
        $exact = false;
        foreach (
            $plan?->event->payload()["definition"]["meetings"] ?? [] as $published
        ) {
            if (
                $published["occurrence_id"] === $occurrence->value &&
                $published["booking_id"] === $row["booking_id"] &&
                $published["offering_publication_id"] ===
                    $d["source"]["publication_id"]
            ) {
                $exact = true;
            }
        }
        [$booking, $current, $source] = $this->source->read($row);
        if (
            !$found ||
            !$exact ||
            $source !== $d["source"] ||
            !OnlineMeetingSource::active($booking, $current) ||
            $term->value !== $source["term_id"]
        ) {
            throw new AccessDeniedException();
        }
    }
    public function open(EntityId $term, EntityId $occurrence): array
    {
        return $this->read($term, $occurrence, false);
    }
    public function launch(EntityId $term, EntityId $occurrence): string
    {
        return $this->read($term, $occurrence, true)["location"];
    }
    private function read(
        EntityId $term,
        EntityId $occurrence,
        bool $launch,
    ): array {
        $owner = $this->access->authenticatedUserId();
        $r =
        $this->repository->occurrence($occurrence) ??
        throw new AccessDeniedException();
        $d = $this->data->open($r);
        $this->own($term, $occurrence, $r, $d);
        [$provider, $connection] = $this->connections->private(
            new EntityId($r["connection_id"]),
        );
        $start = new DateTimeImmutable($d["source"]["starts_at"]);
        $end = new DateTimeImmutable($d["source"]["ends_at"]);
        $opens = $start->modify(
            "-" . $connection["join_before_minutes"] . " minutes",
        );
        $now = $this->clock->now();
        $available =
        $r["state"] === "ready" &&
        $r["desired"] === "active" &&
        $d["remote"] !== null &&
        $now >= $opens &&
        $now < $end;
        $result = [
            "state" => $available
                ? "available"
                : ($now < $opens
                    ? "early"
                    : ($now >= $end
                        ? "ended"
                        : "pending")),
            "opens_at" => $opens->format(DATE_ATOM),
            "ends_at" => $end->format(DATE_ATOM),
            "launch" => $available && $provider["provider"] === "bbb",
            "join_url" =>
                $available && $provider["provider"] !== "bbb"
                    ? $d["remote"]["join_url"]
                    : null,
        ];
        if ($launch) {
            if (!$available || $provider["provider"] !== "bbb") {
                throw new AccessDeniedException();
            }
            $person = $this->hosts->person($owner);
            // Team teaching: the primary and every additional instructor retained on this exact offering
            // publication moderate. The timetable check above already refuses anyone no longer assigned.
            $moderator =
            ($owner->value === $d["source"]["faculty_user_id"] &&
            $person->id->value === $d["binding"]["person_id"]) ||
            in_array(
                ["person_id" => $person->id->value, "user_id" => $owner->value],
                $this->source->instructors(
                    new EntityId($d["source"]["publication_id"]),
                ),
                true,
            );
            $gateway = $this->connections->gateway(
                new EntityId($r["connection_id"]),
                $d["binding"]["host"]["account_hash"],
                false,
            );
            $result = [
                "location" => $gateway->launch($d["remote"], [
                    "id" => $owner->value,
                    "name" => mb_substr(
                        $person->givenName . " " . $person->familyName,
                        0,
                        64,
                    ),
                    "moderator" => $moderator,
                ]),
            ];
            if ($this->clock->now() >= $end || $this->clock->now() < $opens) {
                throw new AccessDeniedException();
            }
        }
        if (
            $this->repository->occurrence($occurrence) !== $r ||
            $this->access->authenticatedUserId()->value !== $owner->value
        ) {
            throw new AccessDeniedException();
        }
        // Membership and the protected plan are checked again before disclosing the link.
        $this->own($term, $occurrence, $r, $d);
        if (
            $this->access->authenticatedUserId()->value !== $owner->value ||
            $this->repository->occurrence($occurrence) !== $r
        ) {
            throw new AccessDeniedException();
        }
        if (
            $available &&
            ($this->clock->now() < $opens || $this->clock->now() >= $end)
        ) {
            throw new AccessDeniedException();
        }
        if (
            $launch &&
            $this->hosts->person($owner)->id->value !== $person->id->value
        ) {
            throw new AccessDeniedException();
        }
        return $result;
    }
}
