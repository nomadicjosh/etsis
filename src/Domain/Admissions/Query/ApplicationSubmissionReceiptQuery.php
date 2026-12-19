<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The caller's own form submission, optionally matched to a draft. */
final readonly class ApplicationSubmissionReceiptQuery implements Query
{
    public function __construct(
        public EntityId $submission,
        public EntityId $person,
        #[\SensitiveParameter] public ?array $expected = null,
    ) {
    }
}
