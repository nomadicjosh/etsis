<?php

declare(strict_types=1);

namespace Domain\User\Exception;

use RuntimeException;

final class PublicRegistrationRefusedException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Public prospect registration could not be accepted.');
    }
}
