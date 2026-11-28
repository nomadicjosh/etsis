<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\IsirIntake;
use Symfony\Component\Console\Input\InputOption;

final class ImportIsirCommand extends ConsoleCommand
{
    protected string $name = 'sis:isir:queue';
    protected string $description = 'Queue minimized 2026–27 ISIR records from the approved private server inbox.';

    protected function configure(): void
    {
        parent::configure();
        $this->addOption('actor', null, InputOption::VALUE_REQUIRED, 'Authorized institutional account ULID.');
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'Absolute private inbox source file.');
        $this->addOption(
            'reference',
            null,
            InputOption::VALUE_REQUIRED,
            'Non-sensitive institutional batch reference.',
        );
    }
    public function handle(): int
    {
        $actor = $this->getOptions('actor');
        $file = $this->getOptions('file');
        $reference = $this->getOptions('reference');
        if (!is_string($actor) || !is_string($file) || !is_string($reference)) {
            $this->terminalError('Provide actor, file and reference options.');
            return self::INVALID;
        }
        try {
            $r = $this->codefy->make(IsirIntake::class)->queue(new EntityId($actor), $file, $reference);
        } catch (\Throwable) {
            $this->terminalError(
                'ISIR intake was not queued. Check the private inbox, source format and current duties.',
            );
            return self::FAILURE;
        }
        $this->terminalRaw('Queued import: ' . $r['id'] . '. Records: ' . $r['total'] . '.');
        return self::SUCCESS;
    }
}
