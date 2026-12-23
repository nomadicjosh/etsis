<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\User\ValueObject\InstitutionalSignInSecret;

/**
 * Read back the started attempt that the browser secret owns. The provider address returns sealed under that
 * secret; nothing is recorded, and no attempt answers RecordNotFoundException.
 */
final readonly class InstitutionalAuthorizationQuery implements Query, \JsonSerializable
{
    public function __construct(
        public string $provider,
        #[\SensitiveParameter] public InstitutionalSignInSecret $browser,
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
