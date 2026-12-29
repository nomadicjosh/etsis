<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The accepted result of the caller's own identical answer correction action. */
final readonly class ApplicationAnswerCorrectionOutcomeQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public string $action,
        public int $version,
        public int $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public mixed $value = null,
    ) {
    }
}
