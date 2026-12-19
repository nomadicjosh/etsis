<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class CaseworkPresetsQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CaseworkPresetsQuery|Query $query): array
    {
        /** @var CaseworkPresetsQuery $query */
        return $this->casework->presets($query->application, $query->search, $query->after);
    }
}
