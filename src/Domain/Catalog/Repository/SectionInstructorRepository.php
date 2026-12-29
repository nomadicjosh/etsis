<?php

declare(strict_types=1);

namespace Domain\Catalog\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Team teaching: the section row names the primary instructor; this lists the additional instructors. */
interface SectionInstructorRepository
{
    /** Serialize instructor changes with other section edits. */
    public function lock(EntityId $section): void;

    /** @return array{id:string,code:string,faculty_user_id:?string} */
    public function section(EntityId $section): array;

    /**
     * Current additional instructors, oldest assignment first.
     *
     * @return list<array{user_id:string,person_id:string,name:string,added_at:string}>
     */
    public function additional(EntityId $section): array;

    /** @return array{user_id:string,person_id:string,name:string}|null A person-linked account, or null. */
    public function account(EntityId $user): ?array;

    public function hasFacultyRole(EntityId $user): bool;

    public function add(EntityId $section, EntityId $user, EntityId $person, EntityId $actor, string $at): void;

    /** Name an account as the section's primary instructor. */
    public function setPrimary(EntityId $section, EntityId $user): void;

    /** Ends the current assignment; returns false when the person was not assigned. */
    public function end(EntityId $section, EntityId $user, EntityId $actor, string $at): bool;
}
