<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Application\Modules\ModuleCatalog;
use Codefy\Framework\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ModulesCommand extends Command
{
    public function __construct(private readonly Application $app)
    {
        parent::__construct('sis:modules');
        $this->setDescription('Validate module configuration and list installed and enabled extensions.');
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Print a JSON inventory.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $catalog = ModuleCatalog::fromConfig($this->app->configContainer);
            $modules = $catalog->inventory();
            $catalog->migrations($this->app->publicPath());
        } catch (Throwable $error) {
            $output->writeln(
                'Module configuration could not be validated. ' . $error->getMessage(),
                OutputInterface::OUTPUT_RAW,
            );
            return self::FAILURE;
        }
        if ($input->getOption('json')) {
            $output->writeln(
                json_encode(['api' => ModuleCatalog::API_VERSION, 'modules' => $modules], JSON_THROW_ON_ERROR),
                OutputInterface::OUTPUT_RAW,
            );
        } else {
            $output->writeln('Module API ' . ModuleCatalog::API_VERSION);
            foreach ($modules as $module) {
                $output->writeln(
                    $module['id'] . ' ' . $module['version'] . ' ' . ($module['enabled'] ? 'enabled' : 'disabled'),
                    OutputInterface::OUTPUT_RAW,
                );
            }
        }
        return self::SUCCESS;
    }
}
