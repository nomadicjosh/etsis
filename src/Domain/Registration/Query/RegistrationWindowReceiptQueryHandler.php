<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationWindowService;

final readonly class RegistrationWindowReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationWindowService $windows,
    ) {
    }

    public function handle(RegistrationWindowReceiptQuery|Query $query): array
    {
        /** @var RegistrationWindowReceiptQuery $query */
        return $this->windows->receipt($query->term, $query->publication, $query->compare);
    }
}
