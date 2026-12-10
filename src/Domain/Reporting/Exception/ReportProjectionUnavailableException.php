<?php

declare(strict_types=1);

namespace Domain\Reporting\Exception;

use Domain\Shared\Exception\ValidationException;

/** The current reporting view failed its readiness check. This is not a journal authentication outcome. */
final class ReportProjectionUnavailableException extends ValidationException
{
    public function __construct(public readonly ReportProjectionIssue $projection, string $message)
    {
        parent::__construct([['field' => 'report', 'message' => $message]]);
    }
}
