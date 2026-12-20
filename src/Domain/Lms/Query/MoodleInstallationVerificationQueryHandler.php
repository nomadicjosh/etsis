<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleBindingService;

final readonly class MoodleInstallationVerificationQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleBindingService $bindings,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleInstallationVerificationQuery|Query $query): array
    {
        /** @var MoodleInstallationVerificationQuery $query */
        return $this->bindings->verify();
    }
}
