<?php

declare(strict_types=1);

namespace Domain\Person\Repository;

use Domain\Person\ProfileUpdateRequest;
use Domain\Shared\ValueObject\EntityId;

interface ProfileUpdateRequestRepository
{
    public function find(EntityId $person, EntityId $id): ?ProfileUpdateRequest;
    public function pending(EntityId $person, string $area): bool;
    /** @return list<ProfileUpdateRequest> */
    public function page(
        EntityId $person,
        ?EntityId $owner,
        bool $finished,
        ?EntityId $after,
        ?string $area = null,
    ): array;
    /**
     * Requests ready for staff review across people, newest first, before the given reference: index-bounded.
     * @return list<ProfileUpdateRequest>
     */
    public function awaitingReview(int $limit, ?EntityId $before = null): array;
    public function save(ProfileUpdateRequest $request, ?int $expectedVersion): void;
}
