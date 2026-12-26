<?php

declare(strict_types=1);

namespace Domain\Person\Repository;

use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;

interface PersonAccountRepository
{
    /** @phpstan-impure */
    public function findByUser(EntityId $user): ?Person;
    public function emailInUse(string $email): bool;
    /**
     * Up to two sign-in accounts whose email matches, compared as sign-in compares it (case-insensitive). For private
     * server-side checks only: never return or reveal these accounts to the caller's audience.
     * @return list<EntityId>
     */
    public function emailHolders(#[\SensitiveParameter] string $email): array;
    public function usernameInUse(string $username): bool;
    public function assignInitialIdentifier(EntityId $person, \Domain\Person\ValueObject\InstitutionalId $id): void;
    public function ensure(EntityId $user, string $givenName, string $familyName, ?EntityId $person = null): Person;
    public function updateNames(EntityId $user, string $givenName, string $familyName): void;
}
