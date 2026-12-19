<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One agreement template and its history. */
final readonly class AgreementTemplateQuery implements Query
{
    public function __construct(
        public EntityId $template,
    ) {
    }
}
