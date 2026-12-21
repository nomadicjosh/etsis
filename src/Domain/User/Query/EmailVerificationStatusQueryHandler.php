<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\EmailVerificationService;

final readonly class EmailVerificationStatusQueryHandler implements QueryHandler
{
    public function __construct(
        private EmailVerificationService $verification,
    ) {
    }

    public function handle(EmailVerificationStatusQuery|Query $query): array
    {
        /** @var EmailVerificationStatusQuery $query */
        return $this->verification->status();
    }
}
