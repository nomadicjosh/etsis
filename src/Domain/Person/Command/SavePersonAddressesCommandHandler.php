<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonAddressService;

final readonly class SavePersonAddressesCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonAddressService $addresses,
    ) {
    }

    public function handle(SavePersonAddressesCommand|Command $command): void
    {
        /** @var SavePersonAddressesCommand $command */
        $this->addresses->save($command->addresses, $command->version, $command->staffPerson, $command->expectedOwner);
    }
}
