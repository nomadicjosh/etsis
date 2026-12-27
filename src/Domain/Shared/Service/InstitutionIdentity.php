<?php

declare(strict_types=1);

namespace Domain\Shared\Service;

/**
 * The institution's name for person-facing messages and pages. Returns null when no name is configured, so callers
 * keep their generic wording. The value is institution-entered plain text: escape it for HTML and never place it in
 * a header without a single-line value.
 */
interface InstitutionIdentity
{
    public function name(): ?string;
}
