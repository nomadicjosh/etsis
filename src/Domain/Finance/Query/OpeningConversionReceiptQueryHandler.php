<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class OpeningConversionReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(OpeningConversionReceiptQuery|Query $query): array
    {
        /** @var OpeningConversionReceiptQuery $query */
        return $this->service->confirmed($query->token);
    }
}
