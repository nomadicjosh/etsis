<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Gradebook\Repository\GradebookCheckpoint;
use Throwable;

final class GradebookCheckpointCommand extends ConsoleCommand
{
    public const string NAME = 'sis:gradebook:checkpoint';
    protected string $name = self::NAME;
    protected string $description = 'Capture or compare an encrypted inventory of working gradebook records.';
    protected array $options = [
        ['action', null, 'required', 'capture or compare.'],
        ['key-file', null, 'required', 'Absolute private independent checkpoint key file.'],
        ['file', null, 'required', 'Absolute private gradebook checkpoint path.'],
        ['scope', null, 'required', 'Stable installation scope.'],
        ['rows', null, 'required', 'Combined inventory row limit, 1 through 10000.'],
        ['quiesced', null, 'none', 'Confirm that all gradebook writers are stopped.'],
    ];

    protected function configure(): void
    {
        parent::configure();
        $this->getDefinition()->getOption('rows')->setDefault('2000');
    }

    public function handle(): int
    {
        $action = $this->getOptions('action');
        $file = $this->getOptions('file');
        $key = $this->getOptions('key-file');
        $scope = $this->getOptions('scope');
        $rows = $this->getOptions('rows');
        if (
            !in_array($action, ['capture', 'compare'], true) || $this->getOptions('quiesced') !== true ||
            !is_string($file) || $file === '' || !is_string($key) || $key === '' || $file === $key ||
            !is_string($scope) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:-]{0,63}$/D', $scope) !== 1 ||
            !is_string($rows) || preg_match('/^[1-9][0-9]{0,4}$/D', $rows) !== 1 || (int) $rows > 10000
        ) {
            $this->terminalError('Use --action=capture|compare --file --key-file --scope --quiesced [--rows].');
            return self::INVALID;
        }
        try {
            $checkpoint = $this->codefy->make(GradebookCheckpoint::class);
            if ($action === 'capture') {
                $checkpoint->capture($file, $key, $scope, (int) $rows);
                $this->terminalRaw('Working gradebook checkpoint captured. Keep the file and key separately.');
            } elseif ($checkpoint->matches($file, $key, $scope, (int) $rows)) {
                $this->terminalRaw('Working gradebook records match. Check protected history separately.');
            } else {
                $this->terminalError('Gradebook checkpoint mismatch. Keep the recovered copy isolated.');
                return self::FAILURE;
            }
            return self::SUCCESS;
        } catch (Throwable) {
            $this->terminalError('Gradebook check failed. Check private files, schema and inventory limits.');
            return self::FAILURE;
        }
    }
}
