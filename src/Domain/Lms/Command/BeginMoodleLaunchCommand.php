<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Lms\ValueObject\MoodleLaunchTicket;
use Domain\User\ValueObject\VerifiedLoginCookie;

/** Record a one-use launch for the verified browser owner; only the ticket's hash is stored. */
final readonly class BeginMoodleLaunchCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public VerifiedLoginCookie $cookie,
        #[\SensitiveParameter] public MoodleLaunchTicket $ticket,
    ) {
    }
}
