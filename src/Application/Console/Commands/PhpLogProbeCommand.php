<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Symfony\Component\Console\Output\OutputInterface;
use Infrastructure\Operations\PhpLogProbe;

final class PhpLogProbeCommand extends ConsoleCommand
{
    public const string NAME = 'sis:diagnostics:php-log';

    protected string $name = self::NAME;
    protected string $description = 'Submit a safe marker to this PHP runtime’s error log.';
    protected array $options = [['json', null, 'none', 'Print a JSON result.']];

    public function handle(): int
    {
        $result = PhpLogProbe::submit(web: false);
        $reference = $result['reference'];
        $status = $result['status'];
        if ($this->getOptions('json')) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->output->writeln('PHP error-log probe: ' . $status . '.');
            if ($reference !== null) {
                $this->output->writeln('Probe reference: ' . $reference, OutputInterface::OUTPUT_RAW);
            }
            $this->output->writeln('Delivery is not confirmed. Check the destination used by this runtime.');
        }

        return $status === 'submitted' ? self::SUCCESS : self::FAILURE;
    }
}
