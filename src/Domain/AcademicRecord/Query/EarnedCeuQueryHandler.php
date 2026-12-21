<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\EarnedCeuService;

final readonly class EarnedCeuQueryHandler implements QueryHandler
{
    public function __construct(private EarnedCeuService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(EarnedCeuQuery|Query $query): array
    {
        /** @var EarnedCeuQuery $query */
        $m = $query;
        return $this->service->view($m->student, $m->section, $m->enrollment, $m->removed);
    }
}
