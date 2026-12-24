<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Shared\ValueObject\EntityId;

/**
 * Read-only student facts a ranked waitlist records when it accepts a request. The reader authorizes
 * under the current caller and records nothing. An unavailable fact is null and never matches a group.
 */
interface WaitlistPriorityFacts
{
    /**
     * Only the named facts: program_id (the current primary program), earned_credits_milli (from the
     * verified academic record of the primary pursuit) and needed_for_degree with its
     * degree_requirements_version_id (the course is still required in the primary pursuit's degree audit).
     *
     * @param list<string> $facts
     * @return array<string,mixed>
     */
    public function assess(EntityId $student, EntityId $course, array $facts): array;

    /**
     * Current code and title for configured programs; unknown identities are omitted.
     *
     * @param list<string> $programs
     * @return array<string,array{code:string,title:string}>
     */
    public function programLabels(array $programs): array;
}
