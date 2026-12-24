<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Codefy\Domain\EventSourcing\AggregateChanged;

/** The one recorded lottery draw ordering a ranked section's requests accepted before its draw time. */
final class WaitlistLotteryWasDrawn extends AggregateChanged
{
}
