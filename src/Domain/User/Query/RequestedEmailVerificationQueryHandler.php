<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\EmailVerificationService;

final readonly class RequestedEmailVerificationQueryHandler implements QueryHandler
{
    public function __construct(
        private EmailVerificationService $verification,
    ) {
    }

    public function handle(RequestedEmailVerificationQuery|Query $query): array
    {
        /** @var RequestedEmailVerificationQuery $query */
        return $this->verification->requested($query->version);
    }
}
