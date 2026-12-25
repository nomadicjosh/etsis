<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Registration\Waitlist\WaitlistService;

/**
 * Open seat offers to accept before their deadline, upcoming lottery draws and active waiting places, from the
 * owner's waitlist read. Before a lottery is drawn a waiting place is not yet decided, so the draw time is shown
 * instead of a place number.
 */
final readonly class WaitlistNextSteps
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $items = [];
        foreach ($context->students as $student) {
            $page = $this->waitlists->mine($student);
            if ($page['student_id'] !== $student->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException();
            }
            foreach ($page['items'] as $entry) {
                if ($entry['status'] !== 'active') {
                    continue;
                }
                $params = ['course' => (string) $entry['course_code'], 'section' => (string) $entry['section_code']];
                if (($entry['offer']['open'] ?? false) === true) {
                    $items[] = NextSteps::item('waitlists', 'waitlist_offer', NextSteps::DEADLINE, $params, [
                        'at' => $entry['offer']['expires_at'],
                    ]);
                } elseif (($entry['lottery']['drawn'] ?? true) === false) {
                    $items[] = NextSteps::item('waitlists', 'waitlist_lottery', NextSteps::INFO, $params, [
                        'at' => (string) $entry['lottery']['draw_at'],
                    ]);
                } elseif (is_int($entry['rank'] ?? null)) {
                    $items[] = NextSteps::item('waitlists', 'waitlist_place', NextSteps::INFO, $params + [
                        'rank' => $entry['rank'],
                    ]);
                }
            }
        }
        return $items;
    }
}
