<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentCatalogService;

final readonly class ChangeStudentCatalogCommandHandler implements CommandHandler
{
    public function __construct(private StudentCatalogService $service)
    {
    }

    public function handle(ChangeStudentCatalogCommand|Command $command): void
    {
        /** @var ChangeStudentCatalogCommand $m */
        $m = $command;
        $this->service->commit(
            $m->student,
            $m->assignment,
            $m->catalog,
            $m->operation,
            $m->version,
            $m->reason,
            $m->reviewToken,
        );
    }
}
