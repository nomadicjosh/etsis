<?php

declare(strict_types=1);

namespace Domain\Finance\Repository;

use Domain\Finance\TaxFormRequest;
use Domain\Shared\ValueObject\EntityId;

interface TaxFormRequestRepository
{
    public function find(EntityId $id): ?TaxFormRequest;

    /** @return list<TaxFormRequest> */
    public function page(EntityId $actor, ?EntityId $student, ?EntityId $after = null): array;

    /** @return list<TaxFormRequest> */
    public function pending(EntityId $student, EntityId $owner): array;

    public function add(TaxFormRequest $request): void;

    public function finish(TaxFormRequest $request): void;
}
