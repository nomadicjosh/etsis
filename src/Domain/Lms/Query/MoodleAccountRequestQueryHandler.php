<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAccountRequestService;

final readonly class MoodleAccountRequestQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAccountRequestService $requests,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleAccountRequestQuery|Query $query): array
    {
        /** @var MoodleAccountRequestQuery $query */
        return $this->requests->status($query->person);
    }
}
