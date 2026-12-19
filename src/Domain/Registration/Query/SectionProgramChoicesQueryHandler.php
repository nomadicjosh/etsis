<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionProgramPolicyService;

final readonly class SectionProgramChoicesQueryHandler implements QueryHandler
{
    public function __construct(private SectionProgramPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionProgramChoicesQuery|Query $query): array
    {
        /** @var SectionProgramChoicesQuery $q */
        $q = $query;
        return $this->service->choices($q->section, $q->search, $q->after);
    }
}
