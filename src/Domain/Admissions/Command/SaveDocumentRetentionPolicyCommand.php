<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;

/** Change the uploaded document retention periods, checked against the version the staff member opened. */
final readonly class SaveDocumentRetentionPolicyCommand implements Command
{
    public function __construct(public int $applicantYears, public int $studentYears, public int $version)
    {
    }
}
