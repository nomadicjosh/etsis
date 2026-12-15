<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Registration\Service\FacultyScheduleService;
use Domain\Registration\Service\PublishedSectionMeetingPlanReader;
use Domain\Registration\Service\SectionMeetingPlanService;
use Domain\Scheduling\Service\BookingService;
use Domain\Scheduling\TimeSlot;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlBookingCategoryRepository;
use Infrastructure\Persistence\Repository\SqlBookingRepository;
use Infrastructure\Persistence\Repository\SqlFacultyScheduleRepository;
use Infrastructure\Persistence\Repository\SqlRegistrationScheduleRepository;
use Infrastructure\Persistence\Repository\SqlRoomRepository;
use Infrastructure\Persistence\Repository\SqlSectionMeetingPlanRepository;
use SisFixture;

/** Published references only. Owner registration, access changes and downloads use actual HTTP commands. */
final class StudentTimetableJourneySetup
{
    public static function create(SisFixture $sis, array $academic, bool $laterMeeting = false): array
    {
        StudentJourneyStaffSetup::grant($sis, ['sis:scheduling:manage', 'sis:catalog:manage', 'sis:gradebook:manage']);
        $sis->clock->time = new DateTimeImmutable('2027-08-16T10:00:00-07:00')
            ->setTimezone(new DateTimeZone('America/Los_Angeles'));
        $section = new EntityId($academic['section']);
        $bookings = new BookingService(
            new SqlBookingRepository($sis->sql),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            new SqlRoomRepository($sis->sql),
            $sis->clock,
            new SqlBookingCategoryRepository($sis->sql),
            $sis->bookingSections(),
        );
        $room = $sis->room('FICT.TIMETABLE.101', 30);
        $booking = $bookings->request($room, 'Fictional private timetable planning purpose.', [
            new TimeSlot(
                new DateTimeImmutable('2027-08-16T11:00:00-07:00'),
                new DateTimeImmutable('2027-08-16T12:00:00-07:00'),
            ),
        ], section: $section);
        $bookings->approve($booking->id, 0);
        $history = EventStoreFixture::history($sis->connection->queryBuilder());
        $plans = new SqlSectionMeetingPlanRepository($sis->sql, $sis->bookingSections());
        $reader = new PublishedSectionMeetingPlanReader($plans, $history);
        $publications = new SectionMeetingPlanService(
            $plans,
            $history,
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->dropCipher,
            $sis->clock,
            $reader,
            new FacultyScheduleService(
                new SqlFacultyScheduleRepository($sis->sql),
                new SqlRegistrationScheduleRepository($sis->sql),
                $history,
                $reader,
            ),
        );
        $review = $publications->review($section, 'Fictional approved timetable publication.');
        $publications->publish($section, $review['review_token']);
        if ($laterMeeting) {
            $additional = $bookings->request($room, 'Fictional private additional timetable meeting.', [
                new TimeSlot(
                    new DateTimeImmutable('2027-08-17T11:00:00-07:00'),
                    new DateTimeImmutable('2027-08-17T12:00:00-07:00')
                ),
            ], section: $section);
            $bookings->approve($additional->id, 0);
        }
        return ['timetable_date' => '2027-08-16', 'timetable_timezone' => 'America/Los_Angeles'] + $academic;
    }
}
