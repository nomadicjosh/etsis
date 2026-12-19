<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionProgramPolicyService;

final readonly class SectionProgramPolicyQueryHandler implements QueryHandler
{
    public function __construct(private SectionProgramPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionProgramPolicyQuery|Query $query): array
    {
        /** @var SectionProgramPolicyQuery $q */
        $q = $query;
        return $this->service->current($q->section);
    }
}
