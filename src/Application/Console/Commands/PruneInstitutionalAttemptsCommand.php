<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Application;
use Codefy\Framework\Console\ConsoleCommand;
use Domain\User\Service\InstitutionalLoginAttempts;

/** Deployment operator only; bounded counts, no browser material or provider diagnostics. */
final class PruneInstitutionalAttemptsCommand extends ConsoleCommand
{
    protected string $name = 'sis:auth:prune-institutional-attempts';
    protected string $description = 'Preview or remove a bounded batch of expired institutional sign-in attempts.';
    protected array $options = [
        ['apply', null, 'none', 'Remove eligible expired attempts; otherwise preview only.'],
        ['limit', null, 'required', 'Maximum candidates examined (1–500).', '100'],
    ];

    public function __construct(Application $codefy)
    {
        parent::__construct($codefy);
    }

    protected function configure(): void
    {
        parent::configure();
        $this->getDefinition()->getOption('limit')->setDefault('100');
    }

    public function handle(): int
    {
        $limit = $this->getOptions('limit');
        if (!is_string($limit) || preg_match('/^[1-9][0-9]{0,2}$/D', $limit) !== 1 || (int) $limit > 500) {
            $this->terminalError('Use --limit=1..500.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(InstitutionalLoginAttempts::class)->prune(
                apply: $this->getOptions('apply') === true,
                limit: (int) $limit
            );
        } catch (\Throwable) {
            $this->terminalError('Attempt cleanup could not finish. Check migrations and database availability.');
            return self::FAILURE;
        }
        $this->terminalRaw(($result['applied'] ? 'Applied' : 'Preview only; no records changed') . '.');
        $this->terminalRaw('Examined: ' . $result['examined'] . '; eligible: ' . $result['eligible']
            . '; removed: ' . $result['removed'] . '; invalid metadata retained: ' . $result['invalid'] . '.');
        if ($result['batch_full']) {
            $this->terminalRaw('Candidate limit reached; more may remain. Review before another bounded run.');
        }
        return self::SUCCESS;
    }
}
