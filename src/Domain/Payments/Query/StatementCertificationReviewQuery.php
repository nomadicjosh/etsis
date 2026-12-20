<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a statement certification or reopening; it seals a proof and records the review audit. */
final readonly class StatementCertificationReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public ?EntityId $statement,
        public ?int $statementVersion,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public bool $attested,
    ) {
    }
}
