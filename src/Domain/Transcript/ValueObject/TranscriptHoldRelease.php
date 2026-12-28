<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use Domain\Shared\Exception\ValidationException;

/** A staff decision to release one official transcript despite the holds shown in its review, with a reason. */
final readonly class TranscriptHoldRelease
{
    public string $reason;

    public function __construct(#[\SensitiveParameter] string $reason)
    {
        $reason = trim($reason);
        if (
            $reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 500
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([[
                'field' => 'hold_release_reason',
                'message' => 'Give a reason of up to 500 characters for releasing this transcript despite its holds.',
            ]]);
        }
        $this->reason = $reason;
    }

    public static function from(?string $reason): ?self
    {
        return $reason === null || trim($reason) === '' ? null : new self($reason);
    }
}
