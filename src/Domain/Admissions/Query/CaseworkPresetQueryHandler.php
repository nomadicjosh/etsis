<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class CaseworkPresetQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CaseworkPresetQuery|Query $query): array
    {
        /** @var CaseworkPresetQuery $query */
        return $this->casework->preset($query->preset);
    }
}
