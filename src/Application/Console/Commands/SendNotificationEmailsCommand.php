<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Communications\Service\NotificationEmailWorker;

final class SendNotificationEmailsCommand extends ConsoleCommand
{
    protected string $name = 'sis:notifications:email';
    protected string $description = 'Send a bounded batch of owner-consented generic campus notices.';
    protected array $options = [
        ['apply', null, 'none', 'Send eligible queued notices; otherwise show usage only.'],
        ['limit', null, 'required', 'Maximum notices: 1–5; default 1.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use sis:notifications:email --apply --limit=1.');
            return self::SUCCESS;
        }
        $limit = $this->getOptions('limit') ?? '1';
        if (!is_scalar($limit) || !preg_match('/\A[1-5]\z/', (string) $limit)) {
            $this->terminalError('Choose a batch size from 1 to 5.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(NotificationEmailWorker::class)->run((int) $limit);
            $this->terminalRaw('Examined ' . $result['examined'] . '; sent ' . $result['sent']
                . '; uncertain ' . $result['uncertain'] . '; cancelled ' . $result['cancelled']
                . '; waiting ' . $result['waiting'] . '.');
        } catch (\Throwable) {
            $this->terminalError('Notification email processing is unavailable. Check protected configuration.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
