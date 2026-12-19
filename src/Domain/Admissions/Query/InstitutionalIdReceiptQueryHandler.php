<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionsService;

final readonly class InstitutionalIdReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionsService $admissions)
    {
    }

    /** @return array<string,mixed>|null */
    public function handle(InstitutionalIdReceiptQuery|Query $query): ?array
    {
        /** @var InstitutionalIdReceiptQuery $query */
        return $this->admissions->institutionalIdReceipt($query->person, $query->version, $query->submission);
    }
}
