<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Student\Service\StandingCorrectionReviewService;

final class StandingCorrectionReviewsCommand extends ConsoleCommand
{
    public const string NAME = 'sis:standing:correction-reviews';
    protected string $name = self::NAME;
    protected string $description = 'Open standing reviews when a correction changes a decided standing GPA.';
    protected array $options = [
        ['apply', null, 'none', 'Check a batch of students; otherwise show usage only.'],
        ['limit', null, 'required', 'Maximum students: 1-500; default 50.'],
    ];

    public function handle(): int
    {
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Use sis:standing:correction-reviews --apply --limit=50. Standing never changes here; '
                . 'staff review each opened item.');
            return self::SUCCESS;
        }
        $limit = $this->getOptions('limit') ?? '50';
        if (!is_scalar($limit) || !preg_match('/\A[1-9][0-9]{0,2}\z/', (string) $limit) || (int) $limit > 500) {
            $this->terminalError('Choose a batch size from 1 to 500.');
            return self::INVALID;
        }
        try {
            $result = $this->codefy->make(StandingCorrectionReviewService::class)->run((int) $limit);
            $this->terminalRaw('Students checked ' . $result['students'] . '; reviews opened ' . $result['opened']
                . '; refreshed ' . $result['refreshed'] . '; closed ' . $result['closed'] . '; not checked '
                . $result['failed'] . '.');
        } catch (\Throwable) {
            $this->terminalError('Standing correction reviews are unavailable. Check the database and migrations.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
