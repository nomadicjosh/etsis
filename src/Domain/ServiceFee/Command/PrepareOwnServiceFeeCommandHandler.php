<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Repository\CampusRepository;
use Domain\ServiceFee\Service\ServiceFeeService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;

final readonly class PrepareOwnServiceFeeCommandHandler implements CommandHandler
{
    public function __construct(
        private ServiceFeeService $service,
        private CampusRepository $campus,
        private StudentAccess $access,
    ) {
    }

    public function handle(PrepareOwnServiceFeeCommand|Command $command): void
    {
        /** @var PrepareOwnServiceFeeCommand $command */
        $person = $this->campus->personForUser($this->access->authenticatedUserId());
        if ($command->person !== null && $command->person->value !== $person->value) {
            throw new AccessDeniedException();
        }
        $this->service->prepare($person, $command->purpose, $command->target, "owner");
    }
}
