<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Admissions\Service\DocumentRetentionReview;

final class DocumentRetentionCommand extends ConsoleCommand
{
    protected string $name = 'sis:documents:retention';
    protected string $description = 'List people whose uploaded documents are past retention for staff review.';
    protected array $options = [
        ['apply', null, 'none', 'Examine a batch of people; otherwise show usage only.'],
        ['limit', null, 'required', 'Maximum people: 1-500; default 100.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use sis:documents:retention --apply --limit=100. It never deletes a document.');
            return self::SUCCESS;
        }
        $limit = $this->getOptions('limit') ?? '100';
        if (!is_scalar($limit) || !preg_match('/\A[1-9][0-9]{0,2}\z/', (string) $limit) || (int) $limit > 500) {
            $this->terminalError('Choose a batch size from 1 to 500.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(DocumentRetentionReview::class)->scan((int) $limit);
            $this->terminalRaw('Examined ' . $result['examined'] . '; listed for review ' . $result['queued']
                . '; removed from the list ' . $result['removed'] . '; '
                . ($result['wrapped'] ? 'finished a full pass.' : 'continues next run.'));
        } catch (\Throwable) {
            $this->terminalError('Document retention review is unavailable. Check the database and migrations.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
