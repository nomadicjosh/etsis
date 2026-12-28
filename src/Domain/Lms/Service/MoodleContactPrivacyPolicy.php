<?php

declare(strict_types=1);

namespace Domain\Lms\Service;

/** The institution's choice, read fresh each time; on unless an administrator turned it off. */
interface MoodleContactPrivacyPolicy
{
    public function hideRestrictedContact(): bool;
}
