<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;

/** The document retention periods and one page of people waiting for review. */
final readonly class DocumentRetentionReviewQuery implements Query
{
    public function __construct(public ?string $after = null)
    {
    }
}
