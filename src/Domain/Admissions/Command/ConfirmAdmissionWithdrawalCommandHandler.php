<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionWithdrawalService;

final readonly class ConfirmAdmissionWithdrawalCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionWithdrawalService $service)
    {
    }

    public function handle(ConfirmAdmissionWithdrawalCommand|Command $command): void
    {
        /** @var ConfirmAdmissionWithdrawalCommand $command */
        $c = $command;
        $this->service->commit($c->application, $c->reviewToken, $c->mine);
    }
}
