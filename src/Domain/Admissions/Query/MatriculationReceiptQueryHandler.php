<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\MatriculationService;

final readonly class MatriculationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private MatriculationService $matriculation)
    {
    }

    /** @return array<string,mixed> */
    public function handle(MatriculationReceiptQuery|Query $query): array
    {
        /** @var MatriculationReceiptQuery $query */
        return $this->matriculation->receipt($query->application, $query->reviewToken);
    }
}
