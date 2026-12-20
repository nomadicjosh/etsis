<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAdministrationService;

final readonly class MoodleConnectionStatusQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAdministrationService $administration,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleConnectionStatusQuery|Query $query): array
    {
        /** @var MoodleConnectionStatusQuery $query */
        return $this->administration->status();
    }
}
