<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

use Domain\Shared\ValueObject\EntityId;

/** Plain-text mail with one attached calendar (.ics) file. */
interface CalendarMailTransport
{
    /** Verify local configuration without contacting a provider. */
    public function assertReady(): void;

    public function sendWithCalendar(
        EntityId $delivery,
        #[\SensitiveParameter] string $recipient,
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] string $calendar,
        string $filename,
    ): void;
}
