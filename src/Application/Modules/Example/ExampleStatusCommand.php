<?php

declare(strict_types=1);

namespace Application\Modules\Example;

use Codefy\Framework\Application;
use Codefy\Framework\Console\ConsoleCommand;

final class ExampleStatusCommand extends ConsoleCommand
{
    protected string $name = 'module:example:status';
    protected string $description = 'Check whether the example module is active.';

    public function __construct(Application $codefy, private readonly ExampleStatus $status)
    {
        parent::__construct($codefy);
    }

    public function handle(): int
    {
        $this->terminalRaw($this->status->enabled() ? 'Example module is active.' : 'Example module is inactive.');
        return self::SUCCESS;
    }
}
