<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Student\Service\TermCensusService;

final class TermCensusCommand extends ConsoleCommand
{
    public const string NAME = 'sis:census:snapshot';
    protected string $name = self::NAME;
    protected string $description = 'Record census enrollment for terms whose census date has passed.';
    protected array $options = [
        ['apply', null, 'none', 'Record a batch of students; otherwise show usage only.'],
        ['limit', null, 'required', 'Maximum students: 1-500; default 100.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use sis:census:snapshot --apply --limit=100. A recorded census is never changed.');
            return self::SUCCESS;
        }
        $limit = $this->getOptions('limit') ?? '100';
        if (!is_scalar($limit) || !preg_match('/\A[1-9][0-9]{0,2}\z/', (string) $limit) || (int) $limit > 500) {
            $this->terminalError('Choose a batch size from 1 to 500.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(TermCensusService::class)->run((int) $limit);
            $this->terminalRaw('Terms ' . $result['terms'] . '; students examined ' . $result['examined']
                . '; census snapshots published ' . $result['published'] . '.');
        } catch (\Throwable) {
            $this->terminalError('Census enrollment is unavailable. Check the database and migrations.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
