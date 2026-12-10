<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlPersonContactReconciliation;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcilePersonContactCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:person-contact';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or repair one existing contact projection from verified Person history.';
    protected array $options = [
        ['person', null, 'required', 'Internal Person ULID.'],
        ['events', null, 'required', 'Replay allowance from 1 to 2000 events.'],
        ['apply', null, 'none', 'Replace the verified contact projection during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $person = $this->getOptions('person');
            $limit = $this->getOptions('events') ?? '500';
            if (
                !is_string($person) || !is_string($limit) || preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 ||
                (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $result = ['status' => $this->codefy->make(SqlPersonContactReconciliation::class)->run(
                new EntityId($person),
                $this->getOptions('apply') === true,
                (int) $limit,
            )];
        } catch (InvalidArgumentException) {
            $result = ['status' => 'invalid_input'];
        } catch (HistoryReadLimitException) {
            $result = ['status' => 'limited'];
        } catch (ConcurrentModificationException) {
            $result = ['status' => 'changed'];
        } catch (CorruptHistoryException $failure) {
            $result = ['status' => 'not_verified', 'failure_kind' => $failure->kind->value];
        } catch (Throwable) {
            $result = ['status' => 'not_verified'];
        }

        if ($this->getOptions('json') === true) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalRaw('Person contact projection: ' . $result['status'] . '.');
            if (isset($result['failure_kind'])) {
                $this->terminalRaw('Failure kind: ' . $result['failure_kind'] . '.');
            }
        }

        return match ($result['status']) {
            'ready', 'applied' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed', 'limited' => 3,
            default => self::FAILURE,
        };
    }
}
