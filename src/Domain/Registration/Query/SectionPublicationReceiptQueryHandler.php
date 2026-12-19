<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionPublicationWorkflow;

final readonly class SectionPublicationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private SectionPublicationWorkflow $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionPublicationReceiptQuery|Query $query): array
    {
        /** @var SectionPublicationReceiptQuery $q */
        $q = $query;
        return $this->service->published($q->section, $q->token);
    }
}
