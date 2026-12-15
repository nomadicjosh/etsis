<?php

declare(strict_types=1);

namespace Domain\Person\ValueObject;

use Domain\Shared\Exception\ValidationException;

final class ProfileCorrectionReason
{
    public static function normalize(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim($reason, " \t\n\r");
        if (
            $reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 1000
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([
                ['field' => 'reason', 'message' => 'Enter a profile correction reason of 1–1,000 characters.'],
            ]);
        }
        return $reason;
    }
}
