<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The saved section draft and assistance availability. */
final readonly class SectionAssistancePreviewQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
