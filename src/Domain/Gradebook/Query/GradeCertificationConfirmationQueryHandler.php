<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeCertificationService;

final readonly class GradeCertificationConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private GradeCertificationService $certifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeCertificationConfirmationQuery|Query $query): array
    {
        /** @var GradeCertificationConfirmationQuery $m */
        $m = $query;
        return $this->certifications->confirmed(
            $m->section,
            $m->operation,
            $m->revision,
            $m->expectedVersion,
            $m->reason,
            $m->acknowledged,
            $m->token,
        );
    }
}
