<?php

declare(strict_types=1);

namespace Domain\User\Service;

use function Codefy\Framework\Helpers\trans;

/** Static recovery only; never retain an upstream exception, body, token or recipient. */
final class InstitutionalSignInException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct(trans(
            'Institutional sign-in could not be verified. Use email and password or contact staff.'
        ));
    }
}
