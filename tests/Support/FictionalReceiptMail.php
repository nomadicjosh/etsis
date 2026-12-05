<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Communications\Service\MailTransport;
use Domain\Shared\ValueObject\EntityId;

/** No network, inbox, body or recipient persistence; only fictional message comparison hashes. */
final readonly class FictionalReceiptMail implements MailTransport
{
    public function __construct(private string $statistics, private bool $uncertain)
    {
    }

    public function assertReady(): void
    {
    }

    public function send(
        EntityId $delivery,
        #[\SensitiveParameter] string $recipient,
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
    ): void {
        if (
            !str_ends_with($recipient, '@example.invalid')
            || !str_contains($body, 'USD 30.00')
            || preg_match('/Browser Student|cs_test_|sk_test_|whsec_|withdrawal\.|campus\.example/', $body)
        ) {
            throw new \LogicException('Fictional receipt privacy assertion failed.');
        }
        $hashes = is_file($this->statistics)
        ? json_decode(file_get_contents($this->statistics), true, flags: JSON_THROW_ON_ERROR) : [];
        $hashes[] = ['recipient' => hash('sha256', $recipient), 'message' => hash('sha256', $subject . $body)];
        file_put_contents($this->statistics, json_encode($hashes, JSON_THROW_ON_ERROR));
        if ($this->uncertain) {
            throw new \RuntimeException('Fictional uncertain mail acknowledgment.');
        }
    }
}
