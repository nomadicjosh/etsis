<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record due expirations and issue timed seat offers for one section now, for authorized staff. */
final readonly class IssueWaitlistOffersCommand implements Command
{
    public function __construct(public EntityId $section)
    {
    }
}
