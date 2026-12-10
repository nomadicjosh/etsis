<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlAdvisingDateReconciliation;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileAdvisingDatesCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:advising-dates';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or deliberately rebuild reporting dates for one advising check-in.';
    protected array $options = [
        ['check-in', null, 'required', 'Internal advising check-in ULID.'],
        ['apply', null, 'none', 'Rebuild verified date columns. Default is read-only inspection.'],
        ['json', null, 'none', 'Print the fixed status.'],
    ];

    public function handle(): int
    {
        try {
            $checkIn = $this->getOptions('check-in');
            if (!is_string($checkIn)) {
                throw new InvalidArgumentException();
            }
            $status = $this->codefy->make(SqlAdvisingDateReconciliation::class)
                ->run(new EntityId($checkIn), $this->getOptions('apply') === true);
        } catch (InvalidArgumentException) {
            $status = 'invalid_input';
        } catch (ConcurrentModificationException) {
            $status = 'changed';
        } catch (Throwable) {
            $status = 'not_verified';
        }

        if ($this->getOptions('json') === true) {
            $this->output->writeln(
                json_encode(['status' => $status], JSON_THROW_ON_ERROR),
                OutputInterface::OUTPUT_RAW,
            );
        } else {
            $this->terminalRaw('Advising check-in reporting dates: ' . $status . '.');
        }

        return match ($status) {
            'ready', 'applied' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed' => 3,
            default => self::FAILURE,
        };
    }
}
