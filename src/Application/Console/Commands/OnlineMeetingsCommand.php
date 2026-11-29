<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Scheduling\Service\OnlineMeetingWorker;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

final class OnlineMeetingsCommand extends ConsoleCommand
{
    protected string $name = "sis:meetings:sync";
    protected string $description = "Process at most one online class meeting, without exposing provider details.";

    protected function configure(): void
    {
        parent::configure();
        $this->addOption(
            "apply",
            null,
            InputOption::VALUE_NONE,
            "Allow one bounded server-side provider operation.",
        );
    }

    public function handle(): int
    {
        if (!$this->getOptions("apply")) {
            $this->terminalRaw(
                "No work started. Use --apply to process at most one meeting.",
            );
            return self::SUCCESS;
        }
        try {
            $counts = $this->codefy->make(OnlineMeetingWorker::class)->run();
            foreach ($counts as $name => $count) {
                $this->terminalRaw($name . ": " . $count);
            }
            return $counts["pending"] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (Throwable) {
            $this->terminalError(
                "Meeting processing stopped. Review private connection settings and reconciliation.",
            );
            return self::FAILURE;
        }
    }
}
