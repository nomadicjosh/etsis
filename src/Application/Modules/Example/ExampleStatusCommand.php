<?php

declare(strict_types=1);

namespace Application\Modules\Example;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class ExampleStatusCommand extends Command
{
    public function __construct(private readonly ExampleStatus $status)
    {
        parent::__construct('module:example:status');
        $this->setDescription('Check whether the example module is active.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln($this->status->enabled() ? 'Example module is active.' : 'Example module is inactive.');
        return self::SUCCESS;
    }
}
