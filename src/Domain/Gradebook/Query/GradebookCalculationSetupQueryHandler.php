<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class GradebookCalculationSetupQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradebookCalculationSetupQuery|Query $query): array
    {
        /** @var GradebookCalculationSetupQuery $query */
        $q = $query;
        return $this->gradebook->calculationSetup($q->section);
    }
}
