<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleBindingService;

final readonly class MoodleInstallationQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleBindingService $bindings,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleInstallationQuery|Query $query): array
    {
        /** @var MoodleInstallationQuery $query */
        return $this->bindings->status();
    }
}
