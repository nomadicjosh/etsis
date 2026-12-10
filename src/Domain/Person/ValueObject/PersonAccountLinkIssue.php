<?php

declare(strict_types=1);

namespace Domain\Person\ValueObject;

enum PersonAccountLinkIssue: string
{
    case RecordedOwnerMismatch = 'recorded_owner_mismatch';
    case OwnerNotLinked = 'owner_not_linked';
    case AccountMissing = 'account_missing';
    case LinkNotUnique = 'link_not_unique';
    case AccountNameMismatch = 'account_name_mismatch';
}
