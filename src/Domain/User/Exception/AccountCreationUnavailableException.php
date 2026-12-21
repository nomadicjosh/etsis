<?php

declare(strict_types=1);

namespace Domain\User\Exception;

/** Public account creation could not be stored; the reason was already reported to the visitor. */
final class AccountCreationUnavailableException extends \RuntimeException
{
}
