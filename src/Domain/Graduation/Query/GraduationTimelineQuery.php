<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a pursuit's audited graduation history. */
final readonly class GraduationTimelineQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public ?string $cursor = null,
    ) {
    }
}
