<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The accepted result of this actor's exact follow-up submission. */
final readonly class AdmissionChangeRequestOutcomeQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public bool $mine,
        public string $action,
        public int $version,
        public int $revision,
        #[\SensitiveParameter] public string $message,
        public ?string $area = null,
    ) {
    }
}
