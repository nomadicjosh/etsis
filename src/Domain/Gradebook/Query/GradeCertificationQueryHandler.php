<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeCertificationService;

final readonly class GradeCertificationQueryHandler implements QueryHandler
{
    public function __construct(private GradeCertificationService $certifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeCertificationQuery|Query $query): array
    {
        /** @var GradeCertificationQuery $m */
        $m = $query;
        return $this->certifications->detail($m->section, $m->operation);
    }
}
