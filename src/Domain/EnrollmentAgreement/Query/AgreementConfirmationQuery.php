<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;

/** The receipt of a confirmed agreement instruction. */
final readonly class AgreementConfirmationQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public array $instruction,
        public string $mode,
    ) {
    }
}
