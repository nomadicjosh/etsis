<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionPolicyService;

final readonly class AdmissionPolicyQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionPolicyService $policies)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionPolicyQuery|Query $query): array
    {
        /** @var AdmissionPolicyQuery $query */
        return $this->policies->current();
    }
}
