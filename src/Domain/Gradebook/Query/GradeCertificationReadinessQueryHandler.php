<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeCertificationService;

final readonly class GradeCertificationReadinessQueryHandler implements QueryHandler
{
    public function __construct(private GradeCertificationService $certifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeCertificationReadinessQuery|Query $query): array
    {
        /** @var GradeCertificationReadinessQuery $m */
        $m = $query;
        return $this->certifications->readiness($m->section);
    }
}
