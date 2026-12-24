<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a term's waitlist seat offer windows and seal a proof; records nothing. */
final readonly class WaitlistOfferWindowsReviewQuery implements Query
{
    public function __construct(
        public EntityId $term,
        /** @var list<array{offer_hours:int,starts_at?:string}> */
        public array $steps,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
