<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleBindingService;

final readonly class MoodleInstallationApprovalQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleBindingService $bindings,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleInstallationApprovalQuery|Query $query): array
    {
        /** @var MoodleInstallationApprovalQuery $query */
        return $this->bindings->confirmed($query->token);
    }
}
