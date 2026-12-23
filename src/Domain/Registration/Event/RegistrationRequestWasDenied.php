<?php

declare(strict_types=1);

namespace Domain\Registration\Event;

use Codefy\Domain\EventSourcing\AggregateChanged;

/** A reviewed registration confirmation that reached final checks and was refused; no seat or charge resulted. */
final class RegistrationRequestWasDenied extends AggregateChanged
{
}
