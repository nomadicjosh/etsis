<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CatalogEditor;
use Domain\Registration\Section;
use Domain\Shared\ValueObject\EntityId;

final readonly class SaveCatalogSectionCommandHandler implements CommandHandler
{
    public function __construct(
        private CatalogEditor $editor,
    ) {
    }

    public function handle(SaveCatalogSectionCommand|Command $command): void
    {
        /** @var SaveCatalogSectionCommand $command */
        $existing = $this->editor->view("sections", $command->id);
        $this->editor->section(
            new Section(
                $command->id,
                new EntityId((string) $existing["course_id"]),
                new EntityId((string) $existing["term_id"]),
                $command->facultyUserId,
                $command->code,
                $command->capacity,
                $command->active,
                $command->webRegistration,
                $command->fee,
                $command->deliveryMode,
                minimumEnrollment: $command->minimumEnrollment,
            ),
            $command->revision,
        );
    }
}
