<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionPublicationService;

final readonly class SectionVersionSelectionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private SectionPublicationService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionVersionSelectionReceiptQuery|Query $query): array
    {
        /** @var SectionVersionSelectionReceiptQuery $q */
        $q = $query;
        return $this->service->selected($q->section, $q->token);
    }
}
