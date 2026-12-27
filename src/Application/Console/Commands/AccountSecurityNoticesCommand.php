<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\User\Service\AccountSecurityNoticeWorker;

final class AccountSecurityNoticesCommand extends ConsoleCommand
{
    protected string $name = 'sis:accounts:security-notices';
    protected string $description = 'Send a bounded batch of account security notices and discard expired ones.';
    protected array $options = [
        ['apply', null, 'none', 'Send queued notices; otherwise show usage only.'],
        ['limit', null, 'required', 'Maximum notices: 1–20; default 10.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use sis:accounts:security-notices --apply --limit=10.');
            return self::SUCCESS;
        }
        $limit = $this->getOptions('limit') ?? '10';
        if (!is_scalar($limit) || !preg_match('/\A[1-9][0-9]?\z/', (string) $limit) || (int) $limit > 20) {
            $this->terminalError('Choose a batch size from 1 to 20.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(AccountSecurityNoticeWorker::class)->run((int) $limit);
            $this->terminalRaw('Examined ' . $result['examined'] . '; sent ' . $result['sent']
                . '; uncertain ' . $result['uncertain'] . '; discarded ' . $result['discarded']
                . '; expired ' . $result['expired'] . '; waiting ' . $result['waiting'] . '.');
        } catch (\Throwable) {
            $this->terminalError('Account security notices are unavailable. Check protected configuration.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
