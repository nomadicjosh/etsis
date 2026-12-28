<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Advising\Service\AdvisingRetention;

final class AdvisingRetentionCommand extends ConsoleCommand
{
    protected string $name = 'sis:advising:retention';
    protected string $description = 'List students whose advising records are past retention for staff review.';
    protected array $options = [
        ['apply', null, 'none', 'Examine a batch of students; otherwise show usage only.'],
        ['limit', null, 'required', 'Maximum students: 1-500; default 200.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use sis:advising:retention --apply --limit=200. It never deletes advising records.');
            return self::SUCCESS;
        }
        $limit = $this->getOptions('limit') ?? '200';
        if (!is_scalar($limit) || !preg_match('/\A[1-9][0-9]{0,2}\z/', (string) $limit) || (int) $limit > 500) {
            $this->terminalError('Choose a batch size from 1 to 500.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(AdvisingRetention::class)->scan((int) $limit);
            $this->terminalRaw('Examined ' . $result['examined'] . '; listed for review ' . $result['queued']
                . '; removed from the list ' . $result['removed'] . '; '
                . ($result['wrapped'] ? 'finished a full pass.' : 'continues next run.'));
        } catch (\Throwable) {
            $this->terminalError('Advising record retention is unavailable. Check the database and migrations.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
