<?php

declare(strict_types=1);

namespace Domain\Shared\EventSourcing;

/**
 * A trusted operator contained this stream during an incident. New appends wait; reads, retries of accepted
 * operations and every other stream keep working. Carries no identifiers.
 */
final class StreamContainedException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct("This record is temporarily locked while it is checked.");
    }
}
