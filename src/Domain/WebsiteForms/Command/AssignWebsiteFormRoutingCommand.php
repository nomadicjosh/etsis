<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Grants or revokes an account's website form routing scope. */
final readonly class AssignWebsiteFormRoutingCommand implements Command
{
    public function __construct(
        public string $kind,
        public string $scope,
        public string $form,
        public EntityId $user,
        public bool $grant,
        public ?EntityId $expected,
    ) {
    }
}
