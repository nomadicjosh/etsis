<?php

declare(strict_types=1);

namespace Domain\Registration\Repository;

/** Current revision/serialization support only; publications remain in the one protected event journal. */
interface GraduateRegistrationPolicyState
{
    /** The counter under an exclusive lock, before publishing. */
    public function current(): int;
    /** The counter under a shared lock, for a registration that reads the policy. Publication waits for it. */
    public function shared(): int;
    public function advance(int $expected): void;
}
