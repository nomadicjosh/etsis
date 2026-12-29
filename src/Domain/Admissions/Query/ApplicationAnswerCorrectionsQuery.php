<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of an application's answer correction requests with the current answers they refer to. */
final readonly class ApplicationAnswerCorrectionsQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $mine,
        public bool $finished = false,
        public ?EntityId $after = null,
    ) {
    }
}
