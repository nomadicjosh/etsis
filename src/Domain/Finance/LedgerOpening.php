<?php

declare(strict_types=1);

namespace Domain\Finance;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Finance\Event\LedgerOpeningWasRecorded;
use Domain\Finance\ValueObject\OpeningPosition;

/** A genuine conversion decision; never a reconstructed historical journal. */
final class LedgerOpening extends EventSourcedAggregate
{
    protected function whenLedgerOpeningWasRecorded(LedgerOpeningWasRecorded $event): void
    {
        OpeningPosition::validate($event->payload()['definition']);
    }
}
