<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Advising bounded context: binds the ports declared under Domain\Advising. */
final class AdvisingServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Advising\Repository\AdvisingAvailabilityRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisingAvailabilityRepository::class,
            \Domain\Advising\Repository\BookingPolicyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlBookingPolicyRepository::class,
            \Domain\Advising\Repository\AdvisingClassScheduleRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisingClassScheduleRepository::class,
            \Domain\Advising\Repository\AdvisingAvailabilitySeriesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisingAvailabilitySeriesRepository::class,
            \Domain\Advising\Repository\AdvisingAppointmentRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisingAppointmentRepository::class,
            \Domain\Advising\Repository\AdvisingCheckInRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisingCheckInRepository::class,
            \Domain\Advising\Repository\AdvisorRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisorRepository::class,
            \Domain\Advising\Service\AdvisorProgressAccess::class => \Domain\Advising\Service\AdvisorService::class,
            \Domain\Advising\Repository\AdvisingRetentionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisingRetentionRepository::class,
            \Domain\Advising\Repository\AdvisingUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdvisingUpdatesRepository::class,
            \Domain\Advising\Repository\AppointmentReminderRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAppointmentReminderRepository::class,
            \Domain\Advising\Service\AppointmentReminderComposer::class =>
                \Application\View\AppointmentReminderEmail::class,
        ];
    }
}
