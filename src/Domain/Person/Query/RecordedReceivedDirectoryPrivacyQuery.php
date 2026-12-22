<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\ValueObject\EntityId;

/** The recorded privacy request's receipt; records nothing. */
final readonly class RecordedReceivedDirectoryPrivacyQuery implements Query
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public ReceivedDirectoryPrivacyRequest $request,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
