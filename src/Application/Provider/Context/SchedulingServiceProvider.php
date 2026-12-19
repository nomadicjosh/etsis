<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Scheduling bounded context: binds the ports declared under Domain\Scheduling. */
final class SchedulingServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Scheduling\Repository\RoomRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRoomRepository::class,
            \Domain\Scheduling\Repository\BuildingRepository::class =>
                \Infrastructure\Persistence\Repository\SqlBuildingRepository::class,
            \Domain\Scheduling\Repository\BookingCategoryRepository::class =>
                \Infrastructure\Persistence\Repository\SqlBookingCategoryRepository::class,
            \Domain\Scheduling\Repository\BookingSectionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlBookingSectionRepository::class,
            \Domain\Scheduling\Repository\AcademicTimetableRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAcademicTimetableRepository::class,
            \Domain\Scheduling\Repository\PublicEventRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPublicEventRepository::class,
            \Domain\Scheduling\Repository\OnlineMeetingRepository::class =>
                \Infrastructure\Persistence\Repository\SqlOnlineMeetingRepository::class,
            \Domain\Scheduling\Service\OnlineMeetingGateways::class =>
                \Infrastructure\Conferencing\MeetingGateways::class,
            \Domain\Scheduling\Service\OnlineMeetingLocks::class =>
                \Infrastructure\Operations\LocalOnlineMeetingLocks::class,
            \Domain\Scheduling\Repository\BookingRepository::class =>
                \Infrastructure\Persistence\Repository\SqlBookingRepository::class,
            \Domain\Scheduling\Service\TimetableCalendarFormat::class =>
                \Application\View\AcademicTimetableCalendar::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Infrastructure\Conferencing\MeetingGateways::class, static fn() =>
            new \Infrastructure\Conferencing\MeetingGateways());
        $this->codefy->delegate(\Infrastructure\Operations\LocalOnlineMeetingLocks::class, static fn() =>
            new \Infrastructure\Operations\LocalOnlineMeetingLocks(
                \Codefy\Framework\Helpers\storage_path('framework/online-meeting-locks'),
            ));
        $this->codefy->delegate(\Domain\Scheduling\Service\BookingService::class, fn() =>
            new \Domain\Scheduling\Service\BookingService(
                $this->codefy->make(\Domain\Scheduling\Repository\BookingRepository::class),
                $this->codefy->make(\Domain\Shared\Security\StudentAccess::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Audit\Repository\AuditTrail::class),
                $this->codefy->make(\Domain\Scheduling\Repository\RoomRepository::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->make(\Domain\Scheduling\Repository\BookingCategoryRepository::class),
                $this->codefy->make(\Domain\Scheduling\Repository\BookingSectionRepository::class),
                $this->codefy->make(\Domain\Scheduling\Service\OnlineMeetingPlanner::class),
            ));
        $this->codefy->delegate(\Domain\Scheduling\Service\AcademicTimetableService::class, fn() =>
            new \Domain\Scheduling\Service\AcademicTimetableService(
                $this->codefy->make(\Domain\Scheduling\Repository\AcademicTimetableRepository::class),
                $this->codefy->make(\Domain\Registration\Service\PublishedSectionMeetingPlanReader::class),
                $this->codefy->make(\Domain\Shared\Security\StudentAccess::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->make(\Domain\Scheduling\Repository\OnlineMeetingRepository::class),
            ));
    }
}
