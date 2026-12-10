<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Application\Modules\ModuleCatalog;
use Codefy\Framework\Console\ConsoleCommand;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ModulesCommand extends ConsoleCommand
{
    protected string $name = 'sis:modules';
    protected string $description = 'Validate module configuration and list installed and enabled extensions.';
    protected array $options = [['json', null, 'none', 'Print a JSON inventory.']];

    public function handle(): int
    {
        try {
            $catalog = ModuleCatalog::fromConfig($this->codefy->configContainer);
            $modules = $catalog->inventory();
            $catalog->migrations($this->codefy->publicPath());
        } catch (Throwable $error) {
            $this->output->writeln(
                'Module configuration could not be validated. ' . $error->getMessage(),
                OutputInterface::OUTPUT_RAW,
            );
            return self::FAILURE;
        }
        if ($this->getOptions('json')) {
            $this->output->writeln(
                json_encode(['api' => ModuleCatalog::API_VERSION, 'modules' => $modules], JSON_THROW_ON_ERROR),
                OutputInterface::OUTPUT_RAW,
            );
        } else {
            $this->output->writeln('Module API ' . ModuleCatalog::API_VERSION);
            foreach ($modules as $module) {
                $this->output->writeln(
                    $module['id'] . ' ' . $module['version'] . ' ' . ($module['enabled'] ? 'enabled' : 'disabled'),
                    OutputInterface::OUTPUT_RAW,
                );
            }
        }
        return self::SUCCESS;
    }
}
