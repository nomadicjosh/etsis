<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalSignInHandoff;
use Domain\User\ValueObject\InstitutionalSessionReceipt;

final readonly class InstitutionalSessionQueryHandler implements QueryHandler
{
    public function __construct(
        private InstitutionalSignInHandoff $handoff,
    ) {
    }

    public function handle(InstitutionalSessionQuery|Query $query): InstitutionalSessionReceipt
    {
        /** @var InstitutionalSessionQuery $query */
        return new InstitutionalSessionReceipt($this->handoff->take($query->handoff->hash()));
    }
}
