<?php

declare(strict_types=1);

namespace Domain\Payments\ValueObject;

/** Deliberate per-checkout choices, never notification preferences. */
final readonly class ReceiptChoice implements \JsonSerializable
{
    public function __construct(
        public bool $student = false,
        public bool $payer = false,
        public ?string $payerEmail = null,
    ) {
        PayerSchema::email($payerEmail);
        if ($payer !== ($payerEmail !== null)) {
            throw new \InvalidArgumentException(
                "Provide an email address only when requesting a payer receipt.",
            );
        }
    }
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
    public function __debugInfo(): array
    {
        return ["receipts" => "[protected per-checkout choices]"];
    }
}
