<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\Operations\ConsoleOperationWorker;
use Domain\Shared\ValueObject\EntityId;
use Throwable;

/** A closed server entry point; the only input is an already reviewed private receipt reference. */
final class RunBrowserOperationCommand extends ConsoleCommand
{
    protected string $name = 'sis:operations:run';
    protected string $description = 'Finish one reviewed private browser operation without command output.';
    protected array $options = [
        ['apply', null, 'none', 'Execute one already reviewed operation.'],
        ['operation', null, 'required', 'Opaque accepted operation reference.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use --apply with an already reviewed operation reference. No operation was read.');
            return self::SUCCESS;
        }
        try {
            $id = $this->getOptions('operation');
            if (!is_string($id)) {
                return self::INVALID;
            }
            $operation = new EntityId($id);
            return $this->codefy->make(ConsoleOperationWorker::class)->run($operation)
            ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            // The encrypted receipt, never stdout, carries the bounded outcome.
            return self::FAILURE;
        }
    }
}
