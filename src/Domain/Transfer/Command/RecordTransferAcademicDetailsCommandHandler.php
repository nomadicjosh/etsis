<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferAcademicDetailsService;

final readonly class RecordTransferAcademicDetailsCommandHandler implements CommandHandler
{
    public function __construct(private TransferAcademicDetailsService $service)
    {
    }

    public function handle(RecordTransferAcademicDetailsCommand|Command $command): void
    {
        /** @var RecordTransferAcademicDetailsCommand $command */
        $this->service->commit($command->student, $command->award, $command->token);
    }
}
