<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\RegistrationWindow;
use Domain\Registration\Service\RegistrationWindowService;
use Domain\Shared\ValueObject\DateRange;

final readonly class RegistrationWindowReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationWindowService $windows,
    ) {
    }

    public function handle(RegistrationWindowReviewQuery|Query $query): array
    {
        /** @var RegistrationWindowReviewQuery $query */
        return $this->windows->review(
            $query->term,
            new RegistrationWindow(new DateRange($query->opensAt, $query->closesAt), $query->courseLimit),
            $query->version,
            $query->reason,
        );
    }
}
