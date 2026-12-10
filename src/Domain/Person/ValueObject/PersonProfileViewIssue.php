<?php

declare(strict_types=1);

namespace Domain\Person\ValueObject;

enum PersonProfileViewIssue: string
{
    case Missing = 'missing_projection';
    case Duplicate = 'duplicate_projection';
    case VersionMismatch = 'version_mismatch';
    case Unreadable = 'unreadable_projection';
    case Unexpected = 'unexpected_projection';
    case FactsMismatch = 'facts_mismatch';
}
