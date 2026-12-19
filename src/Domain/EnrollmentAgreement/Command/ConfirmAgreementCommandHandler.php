<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class ConfirmAgreementCommandHandler implements CommandHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(ConfirmAgreementCommand|Command $command): void
    {
        /** @var ConfirmAgreementCommand $command */
        $this->agreements->confirm($command->instruction, $command->mode);
    }
}
