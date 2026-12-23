<?php

declare(strict_types=1);

namespace Domain\Scheduling\Exception;

use function Codefy\Framework\Helpers\trans;

final class OnlineMeetingException extends \RuntimeException
{
    public function __construct(public readonly string $outcome = "unavailable")
    {
        parent::__construct(trans("Online meeting service is unavailable."));
    }
}
