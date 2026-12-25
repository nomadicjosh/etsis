<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Advising\Service\AdvisingAppointmentService;
use Domain\Advising\Service\AdvisingCheckInService;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;

/**
 * Upcoming advising appointments and advisor check-ins awaiting the student's reply, for each of the owner's
 * active program pursuits. Only the time, the advisor's name and the program code are shown; messages, notes and
 * the advisor's written next step stay on the progress page.
 */
final readonly class AdvisingNextSteps
{
    private const int MAXIMUM_STUDENTS = 3;
    private const int MAXIMUM_PURSUITS = 3;

    public function __construct(
        private StudentProgressService $progress,
        private AdvisingAppointmentService $appointments,
        private AdvisingCheckInService $checkIns,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $items = [];
        foreach (array_slice($context->students, 0, self::MAXIMUM_STUDENTS) as $student) {
            $programs = $this->progress->programs($student);
            if ($programs['student_id'] !== $student->value) {
                throw new AccessDeniedException();
            }
            $active = array_filter($programs['items'], static fn(array $row): bool => $row['status'] === 'active');
            foreach (array_slice(array_values($active), 0, self::MAXIMUM_PURSUITS) as $row) {
                $pursuit = new EntityId($row['id']);
                array_push($items, ...$this->pursuit($student, $pursuit, (string) $row['program_code']));
            }
        }
        return $items;
    }

    /** @return list<array<string, mixed>> */
    private function pursuit(EntityId $student, EntityId $pursuit, string $program): array
    {
        $items = [];
        foreach ($this->checkIns->ownerAwaitingReply($student, $pursuit) as $checkIn) {
            $due = is_string($checkIn['due_on']) && $checkIn['due_on'] !== '' ? ['on' => $checkIn['due_on']] : null;
            $items[] = NextSteps::item(
                'advising',
                'advising_checkin',
                $due === null ? NextSteps::ACTION : NextSteps::DEADLINE,
                ['program' => $program],
                $due,
            );
        }
        foreach ($this->appointments->ownerUpcoming($student, $pursuit) as $appointment) {
            $items[] = NextSteps::item(
                'advising',
                'advising_appointment',
                NextSteps::INFO,
                ['program' => $program, 'advisor' => $appointment['host_name']],
                ['at' => $appointment['starts_at']],
            );
        }
        return $items;
    }
}
