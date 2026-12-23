<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

/** Renders an unofficial degree audit document; implementations must never fetch remote resources. */
interface DegreeAuditDocumentRenderer
{
    /** @param array<string,mixed> $document */
    public function html(#[\SensitiveParameter] array $document): string;

    /** @param array<string,mixed> $document */
    public function pdf(#[\SensitiveParameter] array $document): string;
}
