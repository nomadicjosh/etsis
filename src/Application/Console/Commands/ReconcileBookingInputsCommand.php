<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlBookingPolicyRecovery;
use Infrastructure\Projection\SqlMeetingPlanRecovery;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileBookingInputsCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:booking-inputs';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or restore advising booking policies or a published section meeting plan.';
    protected array $options = [
        ['policy', null, 'none', 'Select retained advising booking policy revisions.'],
        ['section', null, 'required', 'Original section ULID.'],
        ['limit', null, 'required', 'Maximum booking policy records or meeting history events, from 1 to 2000.'],
        ['apply', null, 'none', 'Restore the verified views during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $policy = $this->getOptions('policy') === true;
            $section = $this->getOptions('section');
            $limit = $this->getOptions('limit') ?? '500';
            if (
                ($policy ? $section !== null : !is_string($section)) ||
                !is_string($limit) || preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 || (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $apply = $this->getOptions('apply') === true;
            $result = ['status' => $policy
                ? $this->codefy->make(SqlBookingPolicyRecovery::class)->run($apply, (int) $limit)
                : $this->codefy->make(SqlMeetingPlanRecovery::class)->run(
                    new EntityId($section),
                    $apply,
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
            $this->terminalRaw('Booking inputs recovery: ' . $result['status'] . '.');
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
