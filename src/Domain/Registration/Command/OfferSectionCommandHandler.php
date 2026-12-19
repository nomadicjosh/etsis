<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Section;
use Domain\Registration\Service\RegistrarCatalogService;

final readonly class OfferSectionCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrarCatalogService $catalog,
    ) {
    }

    public function handle(OfferSectionCommand|Command $command): void
    {
        /** @var OfferSectionCommand $command */
        $this->catalog->offer(new Section(
            $command->id,
            $command->course,
            $command->term,
            $command->faculty,
            $command->code,
            $command->capacity,
            true,
            $command->webRegistration,
            $command->fee,
            $command->deliveryMode,
            minimumEnrollment: $command->minimumEnrollment,
        ));
    }
}
