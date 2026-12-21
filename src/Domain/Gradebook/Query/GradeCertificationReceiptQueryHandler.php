<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradeCertificationService;

final readonly class GradeCertificationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private GradeCertificationService $certifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeCertificationReceiptQuery|Query $query): array
    {
        /** @var GradeCertificationReceiptQuery $m */
        $m = $query;
        return $this->certifications->decisionReceipt($m->section, $m->operation);
    }
}
