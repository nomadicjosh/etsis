<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Communications\Service\CalendarMailTransport;
use Domain\Shared\ValueObject\EntityId;

/** Fictional transport: records what would be handed off, never a real mailbox. */
final class FictionalReminderMail implements CalendarMailTransport
{
    public bool $fail = false;
    /** @var list<array{delivery:string,recipient:string,subject:string,body:string,calendar:string,filename:string}> */
    public array $sent = [];

    public function assertReady(): void
    {
    }

    public function sendWithCalendar(
        EntityId $delivery,
        string $recipient,
        string $subject,
        string $body,
        string $calendar,
        string $filename,
    ): void {
        if ($this->fail) {
            throw new \DomainException('Fictional handoff could not be confirmed.');
        }
        $this->sent[] = ['delivery' => $delivery->value, 'recipient' => $recipient, 'subject' => $subject,
            'body' => $body, 'calendar' => $calendar, 'filename' => $filename];
    }
}
