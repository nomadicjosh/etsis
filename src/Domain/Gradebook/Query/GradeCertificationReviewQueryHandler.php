<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeCertificationService;

final readonly class GradeCertificationReviewQueryHandler implements QueryHandler
{
    public function __construct(private GradeCertificationService $certifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeCertificationReviewQuery|Query $query): array
    {
        /** @var GradeCertificationReviewQuery $m */
        $m = $query;
        return $this->certifications->review($m->section, $m->reason, $m->acknowledged);
    }
}
