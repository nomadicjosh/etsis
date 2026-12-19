<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews an answer change and seals the instruction to commit; records nothing. */
final readonly class ApplicationAnswerReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public string $action,
        #[\SensitiveParameter] public array $input,
        public bool $mine,
    ) {
    }
}
