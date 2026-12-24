<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Codefy\Domain\EventSourcing\AggregateChanged;

/** A timed seat offer issued to, or expired for, one accepted waitlist request in the section stream. */
final class WaitlistOfferWasChanged extends AggregateChanged
{
}
