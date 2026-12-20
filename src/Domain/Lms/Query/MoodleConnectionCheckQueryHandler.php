<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAdministrationService;

final readonly class MoodleConnectionCheckQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAdministrationService $administration,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleConnectionCheckQuery|Query $query): array
    {
        /** @var MoodleConnectionCheckQuery $query */
        return $this->administration->check();
    }
}
