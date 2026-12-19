<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\TermReportingDefaultService;

final readonly class TermReportingDefaultQueryHandler implements QueryHandler
{
    public function __construct(private TermReportingDefaultService $defaults)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TermReportingDefaultQuery|Query $query): array
    {
        /** @var TermReportingDefaultQuery $query */
        return $this->defaults->show($query->term);
    }
}
