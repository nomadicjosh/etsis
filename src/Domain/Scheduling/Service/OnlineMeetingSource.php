<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Scheduling\Exception\OnlineMeetingException;
use DateTimeZone;
use Domain\Registration\Service\RetainedSectionReader;
use Domain\Scheduling\Booking;
use Domain\Scheduling\BookingOccurrence;
use Domain\Scheduling\Repository\BookingRepository;
use Domain\Scheduling\Repository\BookingSectionRepository;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;

/** Exact original offering/meeting facts, independent of today's course catalog or credentials. */
final readonly class OnlineMeetingSource
{
    public function __construct(
        private BookingRepository $bookings,
        private BookingSectionRepository $sections,
        private RetainedSectionReader $retained,
    ) {
    }
    public function route(EntityId $publication): EntityId
    {
        return new EntityId($this->sections->describe($publication)["id"]);
    }
    public function current(EntityId $section, bool $lock = false): array
    {
        $selected = $this->sections->selected($section, $lock);
        return $this->offering(new EntityId($selected["publication_id"]));
    }
    public function offering(EntityId $publication): array
    {
        $route = $this->sections->describe($publication);
        $versions = $this->retained->definitions(
            [
                [
                    "section_id" => $route["id"],
                    "version_id" => $publication->value,
                ],
            ],
            new HistoryReadBudget(50, 500, 4194304, 3000),
        );
        $d = $versions[$route["id"]][$publication->value];
        if (
            !in_array($d["delivery_mode"], ["online", "hybrid"], true) ||
            $d["faculty_user_id"] === null
        ) {
            throw new OnlineMeetingException("source");
        }
        return [
            "section_id" => $route["id"],
            "publication_id" => $publication->value,
            "faculty_user_id" => $d["faculty_user_id"],
            "term_id" => $d["term_id"],
            "section_code" => $d["code"],
        ];
    }
    public function from(Booking $booking, BookingOccurrence $occurrence): array
    {
        if ($booking->sectionPublicationId === null) {
            throw new OnlineMeetingException("source");
        }
        return $this->occurrence(
            $this->offering($booking->sectionPublicationId),
            $booking,
            $occurrence,
        );
    }
    public function occurrence(
        array $source,
        Booking $booking,
        BookingOccurrence $occurrence,
    ): array {
        $source += [
            "booking_id" => $booking->id->value,
            "occurrence_id" => $occurrence->id->value,
            "starts_at" => $occurrence->time->startsAt
                ->setTimezone(new DateTimeZone("UTC"))
                ->format("Y-m-d\TH:i:s\Z"),
            "ends_at" => $occurrence->time->endsAt
                ->setTimezone(new DateTimeZone("UTC"))
                ->format("Y-m-d\TH:i:s\Z"),
        ];
        return $source;
    }
    public function read(array $row, bool $lock = false): array
    {
        $id = new EntityId($row["booking_id"]);
        if ($lock) {
            $this->bookings->lockBooking($id);
        }
        $booking = $this->bookings->get($id);
        $occurrence = $booking->occurrence(new EntityId($row["occurrence_id"]));
        return [$booking, $occurrence, $this->from($booking, $occurrence)];
    }
    public static function fingerprint(array $source): string
    {
        ksort($source);
        return hash("sha256", json_encode($source, JSON_THROW_ON_ERROR));
    }
    public static function active(
        Booking $booking,
        BookingOccurrence $occurrence,
    ): bool {
        return $booking->status === "approved" &&
        $occurrence->cancelledAt === null;
    }
    public static function plan(
        array $source,
        array $binding,
        EntityId $id,
        ?string $request = null,
    ): array {
        $seconds =
        strtotime($source["ends_at"]) - strtotime($source["starts_at"]);
        if (
            $seconds < 60 ||
            $seconds > 86400 ||
            $seconds % 60 !== 0 ||
            substr($source["starts_at"], 17, 2) !== "00"
        ) {
            throw new OnlineMeetingException("time");
        }
        return [
            "host_id" => $binding["host"]["id"],
            "preparation_minutes" => $binding["preparation_minutes"] ?? 0,
            "starts_at" => $source["starts_at"],
            "ends_at" => $source["ends_at"],
            "duration" => intdiv($seconds, 60),
            "topic" => "Class session " . $id->value,
            "request_id" => $request,
        ];
    }
    public static function matches(array $remote, array $plan): bool
    {
        return $remote["host_id"] === $plan["host_id"] &&
        $remote["topic"] === $plan["topic"] &&
        $remote["starts_at"] === $plan["starts_at"] &&
        $remote["duration"] === $plan["duration"];
    }
}
