<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\EmailVerificationService;

final readonly class ConfirmedEmailVerificationQueryHandler implements QueryHandler
{
    public function __construct(
        private EmailVerificationService $verification,
    ) {
    }

    public function handle(ConfirmedEmailVerificationQuery|Query $query): array
    {
        /** @var ConfirmedEmailVerificationQuery $query */
        return $this->verification->confirmed($query->token);
    }
}
