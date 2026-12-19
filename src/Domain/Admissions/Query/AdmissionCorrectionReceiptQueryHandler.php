<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCorrectionService;

final readonly class AdmissionCorrectionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCorrectionService $corrections)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionCorrectionReceiptQuery|Query $query): array
    {
        /** @var AdmissionCorrectionReceiptQuery $query */
        return $this->corrections->receipt($query->application, $query->reviewToken);
    }
}
