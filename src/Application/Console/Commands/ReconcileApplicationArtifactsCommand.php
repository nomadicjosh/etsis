<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlAdmissionWithdrawalRecovery;
use Infrastructure\Projection\SqlApplicationArtifactsRecovery;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileApplicationArtifactsCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:application-artifacts';

    protected string $name = self::NAME;
    protected string $description = 'Verify admissions offers and restore original and revised answers.';
    protected array $options = [
        ['application', null, 'required', 'Internal application ULID.'],
        ['answer-request', null, 'required', 'Restore only the selected working or cancelled answer request.'],
        ['withdrawal-request', null, 'required', 'Restore only the selected application withdrawal request.'],
        ['events', null, 'required', 'Replay allowance from 1 to 2000 events.'],
        ['apply', null, 'none', 'Restore verified answer artifacts during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $application = $this->getOptions('application');
            $request = $this->getOptions('answer-request');
            $withdrawal = $this->getOptions('withdrawal-request');
            $limit = $this->getOptions('events') ?? '500';
            if (
                !is_string($application) || !is_string($limit) || ($request !== null && !is_string($request)) ||
                ($withdrawal !== null && (!is_string($withdrawal) || $request !== null)) ||
                preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 ||
                (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $id = new EntityId($application);
            $apply = $this->getOptions('apply') === true;
            $status = $withdrawal === null
            ? $this->codefy->make(SqlApplicationArtifactsRecovery::class)->run(
                $id,
                $apply,
                (int) $limit,
                $request === null ? null : new EntityId($request),
            )
            : $this->codefy->make(SqlAdmissionWithdrawalRecovery::class)->run(
                $id,
                new EntityId($withdrawal),
                $apply,
                (int) $limit,
            );
            $result = ['status' => $status];
        } catch (InvalidArgumentException) {
            $result = ['status' => 'invalid_input'];
        } catch (HistoryReadLimitException) {
            $result = ['status' => 'limited'];
        } catch (ConcurrentModificationException) {
            $result = ['status' => 'changed'];
        } catch (HistoryVerificationFailedException $failure) {
            $result = ['status' => 'not_verified', 'failure_kind' => $failure->kind->value,
                'failure_stage' => $failure->stage?->value];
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
            $this->terminalRaw('Application artifact recovery: ' . $result['status'] . '.');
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
            'ready', 'applied' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed', 'limited' => 3,
            default => self::FAILURE,
        };
    }
}
