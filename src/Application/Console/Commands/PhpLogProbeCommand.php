<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class PhpLogProbeCommand extends Command
{
    public const string NAME = 'sis:diagnostics:php-log';

    public function __construct()
    {
        parent::__construct(self::NAME);
        $this->setDescription('Submit a safe marker to this PHP runtime’s error log.');
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Print a JSON result.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $reference = null;
        try {
            $reference = bin2hex(random_bytes(16));
            $accepted = @error_log('etsis.php_log_probe reference=' . $reference);
        } catch (Throwable) {
            $accepted = false;
        }

        $status = $accepted ? 'submitted' : 'unavailable';
        if ($input->getOption('json')) {
            $output->writeln(json_encode([
                'status' => $status,
                'reference' => $reference,
                'delivery_confirmed' => false,
                'records_changed' => false,
            ], JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $output->writeln('PHP error-log probe: ' . $status . '.');
            if ($reference !== null) {
                $output->writeln('Probe reference: ' . $reference, OutputInterface::OUTPUT_RAW);
            }
            $output->writeln('Delivery is not confirmed. Check the destination used by this runtime.');
        }

        return $accepted ? self::SUCCESS : self::FAILURE;
    }
}
