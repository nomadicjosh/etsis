<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Aid\ValueObject\AwardYear;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\IsirIntake;
use Infrastructure\Aid\IsirLayouts;
use Symfony\Component\Console\Input\InputOption;

final class ImportIsirCommand extends ConsoleCommand
{
    protected string $name = 'sis:isir:queue';
    protected string $description = 'Queue minimized ISIR records for an explicit award year from the private inbox.';

    protected function configure(): void
    {
        parent::configure();
        $this->addOption('actor', null, InputOption::VALUE_REQUIRED, 'Authorized institutional account ULID.');
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'Absolute private inbox source file.');
        $this->addOption(
            'award-year',
            null,
            InputOption::VALUE_REQUIRED,
            'Award-year start (2027 means 2027-28). Reviewed layouts: ' . implode(', ', IsirLayouts::years()) . '.',
        );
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
        $year = $this->getOptions('award-year');
        if (
            !is_string($actor) || !is_string($file) || !is_string($reference) ||
            !is_string($year) || preg_match('/^[0-9]{4}$/D', $year) !== 1 ||
            !in_array((int) $year, IsirLayouts::years(), true)
        ) {
            $this->terminalError('Provide actor, file, reference and a reviewed award-year start. See --help.');
            return self::INVALID;
        }
        try {
            $r = $this->codefy->make(IsirIntake::class)->queue(new EntityId($actor), $file, $reference, (int) $year);
        } catch (\Throwable) {
            $this->terminalError(
                'ISIR intake was not queued. Check the private inbox, source format and current duties.',
            );
            return self::FAILURE;
        }
        $this->terminalRaw('Queued award year ' . new AwardYear((int) $year)->label() .
            '. Import: ' . $r['id'] . '. Records: ' . $r['total'] . '.');
        return self::SUCCESS;
    }
}
