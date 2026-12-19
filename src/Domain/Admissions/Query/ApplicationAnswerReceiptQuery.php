<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The caller's own answer change, by its reference. */
final readonly class ApplicationAnswerReceiptQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public string $reference,
        public bool $mine,
    ) {
    }
}
