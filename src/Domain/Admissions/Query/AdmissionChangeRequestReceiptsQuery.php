<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** This actor's follow-up receipts, optionally matched to an exact submission. */
final readonly class AdmissionChangeRequestReceiptsQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public bool $mine,
        #[\SensitiveParameter] public ?array $expected = null,
    ) {
    }
}
