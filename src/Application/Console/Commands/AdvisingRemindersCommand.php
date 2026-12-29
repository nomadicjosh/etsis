<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Advising\Service\AppointmentReminderWorker;

final class AdvisingRemindersCommand extends ConsoleCommand
{
    protected string $name = 'sis:advising:reminders';
    protected string $description = 'Email reminders, with a calendar file, for advising appointments starting within '
    . '24 hours.';
    protected array $options = [
        ['apply', null, 'none', 'Queue and send due reminders; otherwise show usage only.'],
        ['limit', null, 'required', 'Maximum reminders to send: 1-50; default 20.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use sis:advising:reminders --apply --limit=20.');
            return self::SUCCESS;
        }
        $limit = $this->getOptions('limit') ?? '20';
        if (!is_scalar($limit) || !preg_match('/\A[1-9][0-9]?\z/', (string) $limit) || (int) $limit > 50) {
            $this->terminalError('Choose a batch size from 1 to 50.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(AppointmentReminderWorker::class)->run((int) $limit);
            $this->terminalRaw('Queued ' . $result['queued'] . '; examined ' . $result['examined'] . '; sent '
                . $result['sent'] . '; skipped ' . $result['skipped'] . '; uncertain ' . $result['uncertain']
                . '; pruned ' . $result['pruned'] . '.');
        } catch (\Throwable) {
            $this->terminalError('Advising appointment reminders are unavailable. Check protected configuration.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
