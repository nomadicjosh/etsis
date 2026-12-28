<?php

declare(strict_types=1);

namespace Domain\Lms\Repository;

use Domain\Shared\ValueObject\EntityId;

/**
 * Per linked person, whether their Moodle contact details should be hidden and whether Moodle has applied the latest
 * decision. It stores no contact details, restriction reason or office.
 */
interface MoodleContactPrivacyRepository
{
    /**
     * Linked people not checked since $before, never-checked first, oldest check next.
     * @return list<array{person_id:string,moodle_user_id:string}>
     */
    public function due(EntityId $binding, int $before, int $limit): array;

    /** Records a check. A changed decision or Moodle account starts a new version that still has to be applied. */
    public function observe(EntityId $binding, EntityId $person, string $moodleUser, bool $hidden, int $now): void;

    /**
     * Leases one decision Moodle has not applied yet.
     * @return array{id:string,person_id:string,moodle_user_id:string,hidden:bool,version:int,attempts:int}|null
     */
    public function claim(EntityId $binding, int $now, int $leaseSeconds): ?array;

    /** Marks the version applied unless a newer decision replaced it meanwhile. */
    public function applied(EntityId $id, int $version): void;

    /** Keeps the version pending and retries it after $retryAt. */
    public function retry(EntityId $id, int $version, int $retryAt, string $issue): void;
}
