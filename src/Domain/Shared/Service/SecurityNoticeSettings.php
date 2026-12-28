<?php

declare(strict_types=1);

namespace Domain\Shared\Service;

/**
 * The institution's switches for the security notices it may turn off. Notices about sign-in email and password
 * changes are always sent while live mail is enabled; these cover the newer kinds only, and both default on.
 */
interface SecurityNoticeSettings
{
    /** A sign-in from a browser the account has not used before. */
    public function newBrowser(): bool;

    /** Staff turning sign-in off or on, or adding or removing an institutional sign-in link. */
    public function signInAccess(): bool;
}
