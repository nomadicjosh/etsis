<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\ValueObject\EntityId;

/** Review a received privacy request and seal a confirmation proof. */
final readonly class ReviewReceivedDirectoryPrivacyQuery implements Query
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public ReceivedDirectoryPrivacyRequest $request,
    ) {
    }
}
