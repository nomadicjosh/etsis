<?php

declare(strict_types=1);

namespace Domain\Advising\Service;

/** Renders an appointment reminder email and its calendar file. */
interface AppointmentReminderComposer
{
    /**
     * @param array<string,mixed> $appointment The appointment facts.
     * @return array{subject:string,body:string,calendar:string,filename:string}
     */
    public function compose(#[\SensitiveParameter] array $appointment, string $hostName): array;
}
