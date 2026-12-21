<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingCategoryService;

final readonly class CreateBookingCategoryCommandHandler implements CommandHandler
{
    public function __construct(private BookingCategoryService $service)
    {
    }

    public function handle(CreateBookingCategoryCommand|Command $command): void
    {
        /** @var CreateBookingCategoryCommand $command */
        $c = $command;
        $this->service->create($c->code, $c->name, $c->tone, $c->id);
    }
}
