<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed final grade decision. */
final readonly class CommitFinalGradeCommand implements Command
{
    /** The largest review proof the ledger accepts. */
    public const int TOKEN_LIMIT = InstitutionalCreditLedger::REVIEW_TOKEN_LIMIT;

    public function __construct(
        public EntityId $student,
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
