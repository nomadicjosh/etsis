<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\SpecializationPolicyService;

/** Read with the catalog management permission. */
final readonly class SpecializationPolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private SpecializationPolicyService $policies,
    ) {
    }

    public function handle(SpecializationPolicyQuery|Query $query): array
    {
        /** @var SpecializationPolicyQuery $query */
        return $this->policies->settings($query->program);
    }
}
