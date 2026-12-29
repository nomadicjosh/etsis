<?php

declare(strict_types=1);

namespace Domain\Advising\Repository;

use Domain\Advising\AdvisingAppointment;
use Domain\Shared\ValueObject\EntityId;

/** Delivery records for appointment reminder emails: routing and state only, never the message. */
interface AppointmentReminderRepository
{
    /**
     * Queue a reminder for each scheduled appointment starting after $from and no later than $through that has none
     * for its current revision. Returns how many were queued; a revision queued by a concurrent run is skipped.
     */
    public function stage(string $from, string $through, int $limit, int $now): int;

    /**
     * Lease the next reminder to check. A reminder whose send lease ran out may have reached the provider: it comes
     * back marked uncertain and is never handed off again.
     *
     * @return array<string,mixed>|null
     */
    public function claim(int $now): ?array;

    /** The authenticated appointment, or null when it no longer exists or cannot be verified. */
    public function appointment(EntityId $id): ?AdvisingAppointment;

    /** The sign-in email of the account that still owns the student's person record, or null. */
    public function recipient(EntityId $owner, EntityId $student): ?string;

    public function hostName(EntityId $person): ?string;

    public function beginSend(EntityId $id, int $version, int $now): bool;

    /** Record the outcome: skipped from checking, sent or uncertain from sending. */
    public function finish(EntityId $id, int $version, string $state, int $now): void;

    public function prune(int $before, int $limit): int;
}
