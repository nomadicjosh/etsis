<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlPersonProfileReconciliation;
use Infrastructure\Projection\PersonRepairComponent;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcilePersonProfileCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:person-profile';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or repair selected profile projections from verified Person history.';
    protected array $options = [
        ['person', null, 'required', 'Internal Person ULID.'],
        [
            'component', null, 'required',
            'Select person, identifier, account_link, contact, addresses, contact_addresses,'
                . ' emergency_contacts, education or all_profile_views.',
        ],
        ['events', null, 'required', 'Replay allowance from 1 to 2000 events.'],
        ['restore-stale', null, 'none', 'Restore a row that matches an earlier recorded version exactly.'],
        ['apply', null, 'none', 'Replace verified profile projections during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $person = $this->getOptions('person');
            $limit = $this->getOptions('events') ?? '500';
            $value = $this->getOptions('component');
            $component = is_string($value) ? PersonRepairComponent::tryFrom($value) : null;
            if (
                $component === null ||
                !is_string($person) || !is_string($limit) ||
                preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 ||
                (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $result = ['status' => $this->codefy->make(SqlPersonProfileReconciliation::class)->run(
                new EntityId($person),
                $component,
                $this->getOptions('apply') === true,
                (int) $limit,
                $this->getOptions('restore-stale') === true,
            )];
        } catch (InvalidArgumentException) {
            $result = ['status' => 'invalid_input'];
        } catch (HistoryReadLimitException) {
            $result = ['status' => 'limited'];
        } catch (ConcurrentModificationException) {
            $result = ['status' => 'changed'];
        } catch (HistoryVerificationFailedException $failure) {
            $result = [
                'status' => 'not_verified',
                'failure_kind' => $failure->kind->value,
                'failure_stage' => $failure->stage?->value,
            ];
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
            $this->terminalRaw('Person profile projection: ' . $result['status'] . '.');
            if (isset($result['failure_kind'])) {
                $this->terminalRaw('Failure kind: ' . $result['failure_kind'] . '.');
            }
            if (isset($result['failure_stage'])) {
                $this->terminalRaw('Failure stage: ' . $result['failure_stage'] . '.');
            }
            if (isset($result['chain_check'])) {
                $this->terminalRaw('Chain check: ' . $result['chain_check'] . '.');
            }
        }

        return match ($result['status']) {
            'ready', 'applied', 'restored' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'missing_projection', 'needs_reconciliation', 'changed', 'limited' => 3,
            default => self::FAILURE,
        };
    }
}
