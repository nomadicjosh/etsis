<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;

/** Recipients for chosen students. */
final readonly class CampaignStudentRecipientsQuery implements Query
{
    public function __construct(
        public array $students,
    ) {
    }
}
