<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionOfferingAmendmentService;

final readonly class SectionAmendmentReceiptQueryHandler implements QueryHandler
{
    public function __construct(private SectionOfferingAmendmentService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionAmendmentReceiptQuery|Query $query): array
    {
        /** @var SectionAmendmentReceiptQuery $q */
        $q = $query;
        return $this->service->amended($q->section, $q->token);
    }
}
