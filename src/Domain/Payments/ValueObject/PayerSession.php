<?php

declare(strict_types=1);

namespace Domain\Payments\ValueObject;

/** The sealed payer browser session's fixed terms. */
final readonly class PayerSession
{
    /** Seconds a sealed payer session stays valid, both in its claim and in its cookie. */
    public const int LIFETIME = 43200;

    private function __construct()
    {
    }
}
