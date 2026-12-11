<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlEnrollmentLoadPolicyRecovery;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileEnrollmentLoadPolicyCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:load-policy';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or repair one verified enrollment-load policy view.';
    protected array $options = [
        ['institution', null, 'none', 'Select the institutional policy.'],
        ['program', null, 'required', 'Select a policy by its program ULID.'],
        ['events', null, 'required', 'Replay allowance from 1 to 1000 events.'],
        ['apply', null, 'none', 'Restore the verified current policy row during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $program = $this->getOptions('program');
            $institution = $this->getOptions('institution') === true;
            $limit = $this->getOptions('events') ?? '500';
            if (
                ($institution ? $program !== null : !is_string($program)) || !is_string($limit) ||
                preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 ||
                (int) $limit > 1000
            ) {
                throw new InvalidArgumentException();
            }
            $result = ['status' => $this->codefy->make(SqlEnrollmentLoadPolicyRecovery::class)->run(
                $institution ? null : new EntityId($program),
                $this->getOptions('apply') === true,
                (int) $limit,
            )];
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
            $this->terminalRaw('Enrollment-load policy recovery: ' . $result['status'] . '.');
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
            'ready', 'applied', 'unrecorded' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed', 'limited' => 3,
            default => self::FAILURE,
        };
    }
}
