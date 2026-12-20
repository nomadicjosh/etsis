<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundSettingReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundSettingReceiptQuery|Query $query): ?array
    {
        /** @var RefundSettingReceiptQuery $query */
        return $this->service->settingReceipt($query->operation, $query->scope, $query->scopeId);
    }
}
