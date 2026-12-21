<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingCategoryService;

final readonly class EditBookingCategoryCommandHandler implements CommandHandler
{
    public function __construct(private BookingCategoryService $service)
    {
    }

    public function handle(EditBookingCategoryCommand|Command $command): void
    {
        /** @var EditBookingCategoryCommand $command */
        $c = $command;
        $this->service->edit($c->id, $c->code, $c->name, $c->tone, $c->active, $c->version);
    }
}
