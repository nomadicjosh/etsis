<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\SmsSettingsService;

final readonly class ReviewSmsSettingsQueryHandler implements QueryHandler
{
    public function __construct(
        private SmsSettingsService $service,
    ) {
    }

    public function handle(ReviewSmsSettingsQuery|Query $query): array
    {
        /** @var ReviewSmsSettingsQuery $query */
        return $this->service->review($query->input, $query->version, $query->qualified);
    }
}
