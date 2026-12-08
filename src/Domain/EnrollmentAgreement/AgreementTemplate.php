<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\EnrollmentAgreement\ValueObject\AgreementSchema;

final class AgreementTemplate extends EventSourcedAggregate
{
    public const array FIELDS = AgreementSchema::FIELDS;

    public static function validate(array $payload): void
    {
        AgreementSchema::event($payload, true);
    }
}
