<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\Enum\EnrollmentBasis;
use Domain\Shared\ValueObject\EntityId;

/** Confirm the signed-in student's reviewed registration in one section. */
final readonly class ConfirmOwnRegistrationCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $reviewToken,
        public ?int $creditsMilli = null,
        public EnrollmentBasis $basis = EnrollmentBasis::Standard,
        public ?EntityId $assignment = null,
    ) {
    }
}
