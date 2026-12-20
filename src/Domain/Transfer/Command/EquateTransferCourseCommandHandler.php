<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferService;
use Domain\Transfer\TransferEquivalency;

final readonly class EquateTransferCourseCommandHandler implements CommandHandler
{
    public function __construct(private TransferService $service)
    {
    }

    public function handle(EquateTransferCourseCommand|Command $command): void
    {
        /** @var EquateTransferCourseCommand $command */
        $this->service->equate(new TransferEquivalency(
            $command->id,
            $command->institution,
            $command->externalCourse,
            $command->course,
            $command->dates,
            $command->minimumGradeRank,
            $command->creditsMilli,
            $command->awardedGrade,
        ));
    }
}
