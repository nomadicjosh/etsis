<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionDeferralService;

final readonly class ApproveAdmissionEntryTermCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionDeferralService $service)
    {
    }

    public function handle(ApproveAdmissionEntryTermCommand|Command $command): void
    {
        /** @var ApproveAdmissionEntryTermCommand $command */
        $c = $command;
        $this->service->commit($c->application, $c->reviewToken);
    }
}
