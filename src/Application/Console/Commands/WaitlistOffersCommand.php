<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Registration\Waitlist\WaitlistOfferService;

/**
 * Records due lottery draws and expirations and issues timed seat offers, one page of sections at a time, so later
 * sections are never left behind. By default it checks only sections that may have work now; --every-section
 * verifies every section with waiting requests and corrects their recorded scheduling facts. A run stops after the
 * service's page bound and says so. Each section commits separately under its seat lock, so a rerun repeats
 * nothing already recorded. No student, section or offer details enter console output.
 */
final class WaitlistOffersCommand extends ConsoleCommand
{
    public const string NAME = 'sis:waitlists:offers';

    protected string $name = self::NAME;
    protected string $description =
    'Draw due waitlist lotteries, expire passed seat offers and offer open seats to the next requests.';
    protected array $options = [
        ['apply', null, 'none', 'Record lottery draws, expirations and offers; otherwise show usage only.'],
        ['limit', null, 'required', 'Sections with waiting requests checked per page (1-500); every page runs.', '100'],
        ['every-section', null, 'none', 'Check every section with waiting requests, not only those with work due.'],
    ];

    protected function configure(): void
    {
        parent::configure();
        $this->getDefinition()->getOption('limit')->setDefault('100');
    }

    public function handle(): int
    {
        $limit = $this->getOptions('limit');
        if (
            !is_string($limit) || preg_match('/^[1-9][0-9]{0,2}$/D', $limit) !== 1
            || (int) $limit > WaitlistOfferService::MAXIMUM_SWEEP
        ) {
            $this->terminalError('Use --limit=1..500.');
            return self::INVALID;
        }
        if ($this->getOptions('apply') !== true) {
            $this->terminalRaw('Preview only: use --apply to expire passed seat offers and offer open seats.');
            return self::SUCCESS;
        }
        try {
            $result = $this->codefy->make(WaitlistOfferService::class)->sweep(
                (int) $limit,
                everySection: $this->getOptions('every-section') === true,
            );
        } catch (\Throwable) {
            $this->terminalError('Waitlist seat offers could not run. No partial section decision was saved.');
            return self::FAILURE;
        }
        $this->terminalRaw('Applied: ' . $result['sections'] . ' sections checked; ' . $result['offered']
            . ' offered; ' . $result['expired'] . ' expired; ' . $result['skipped'] . ' ineligible skipped; '
            . $result['closing'] . ' skipped as registration closes; '
            . $result['drawn'] . ' lotteries drawn; ' . $result['unavailable'] . ' unavailable'
            . ($result['more'] ? '; more sections remain.' : '.'));
        return $result['unavailable'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
