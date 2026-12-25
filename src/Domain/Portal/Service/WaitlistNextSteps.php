<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Registration\Waitlist\WaitlistService;

/** Open seat offers to accept before their deadline, and active waiting places, from the owner's waitlist read. */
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
