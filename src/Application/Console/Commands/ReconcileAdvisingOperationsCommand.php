<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlAdvisingOperationalRecovery;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileAdvisingOperationsCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:advising-operations';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or repair advising appointment and check-in routing.';
    protected array $options = [
        ['check-in', null, 'required', 'Original advising check-in ULID.'],
        ['appointment', null, 'required', 'Original advising appointment ULID.'],
        ['apply', null, 'none', 'Restore the verified views during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $selectors = array_filter([
                'check-in' => $this->getOptions('check-in'),
                'appointment' => $this->getOptions('appointment'),
            ], static fn ($value): bool => $value !== null);
            $scope = array_key_first($selectors);
            $value = $selectors[$scope] ?? null;
            if (count($selectors) !== 1 || !is_string($value)) {
                throw new InvalidArgumentException();
            }
            $result = ['status' => $this->codefy->make(SqlAdvisingOperationalRecovery::class)->run(
                new EntityId($value),
                $scope === 'appointment',
                $this->getOptions('apply') === true,
            )];
        } catch (InvalidArgumentException) {
            $result = ['status' => 'invalid_input'];
        } catch (ConcurrentModificationException) {
            $result = ['status' => 'changed'];
        } catch (CorruptHistoryException $failure) {
            $result = [
                'status' => 'not_verified',
                'failure_kind' => $failure->kind->value,
                ...$failure->chainCheck === null ? [] : ['chain_check' => $failure->chainCheck->value],
            ];
        } catch (Throwable) {
            $result = ['status' => 'not_verified'];
        }

        if ($this->getOptions('json') === true) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalRaw('Advising operations recovery: ' . $result['status'] . '.');
            if (isset($result['failure_kind'])) {
                $this->terminalRaw('Failure kind: ' . $result['failure_kind'] . '.');
            }
            if (isset($result['chain_check'])) {
                $this->terminalRaw('Chain check: ' . $result['chain_check'] . '.');
            }
        }

        return match ($result['status']) {
            'ready', 'applied' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed', 'schedule_conflict' => 3,
            default => self::FAILURE,
        };
    }
}
