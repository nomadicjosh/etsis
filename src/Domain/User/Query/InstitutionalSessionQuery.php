<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\User\ValueObject\InstitutionalSignInSecret;

/** Take the completed sign-in sealed under the controller's secret, once; none answers RecordNotFoundException. */
final readonly class InstitutionalSessionQuery implements Query, \JsonSerializable
{
    public function __construct(
        #[\SensitiveParameter] public InstitutionalSignInSecret $handoff,
    ) {
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return [static::class => '[protected]'];
    }
}
