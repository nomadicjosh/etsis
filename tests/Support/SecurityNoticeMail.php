<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Communications\Service\MailTransport;
use Domain\Shared\ValueObject\EntityId;

/** Fictional transport: records what would be handed off, never a real mailbox. */
final class SecurityNoticeMail implements MailTransport
{
    public bool $ready = true;
    public bool $fail = false;
    public int $attempts = 0;
    /** @var list<array{delivery:string,recipient:string,subject:string,body:string}> */
    public array $sent = [];

    public function assertReady(): void
    {
        if (!$this->ready) {
            throw new \DomainException('Fictional transport is not ready.');
        }
    }

    public function send(EntityId $delivery, string $recipient, string $subject, string $body): void
    {
        $this->attempts++;
        if ($this->fail) {
            throw new \DomainException('Fictional handoff could not be confirmed.');
        }
        $this->sent[] = ['delivery' => $delivery->value, 'recipient' => $recipient, 'subject' => $subject,
            'body' => $body];
    }
}
