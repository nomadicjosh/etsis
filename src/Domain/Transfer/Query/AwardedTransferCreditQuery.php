<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Transfer\ValueObject\TransferAwardRequest;

/** The credit an original transfer award request accepted. */
final readonly class AwardedTransferCreditQuery implements Query
{
    public function __construct(
        public TransferAwardRequest $request,
    ) {
    }
}
